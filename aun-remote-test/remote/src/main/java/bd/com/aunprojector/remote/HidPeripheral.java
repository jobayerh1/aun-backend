package bd.com.aunprojector.remote;

import android.annotation.SuppressLint;
import android.bluetooth.BluetoothAdapter;
import android.bluetooth.BluetoothDevice;
import android.bluetooth.BluetoothGatt;
import android.bluetooth.BluetoothGattCharacteristic;
import android.bluetooth.BluetoothGattDescriptor;
import android.bluetooth.BluetoothGattServer;
import android.bluetooth.BluetoothGattServerCallback;
import android.bluetooth.BluetoothGattService;
import android.bluetooth.BluetoothManager;
import android.bluetooth.BluetoothProfile;
import android.bluetooth.BluetoothStatusCodes;
import android.bluetooth.le.AdvertiseCallback;
import android.bluetooth.le.AdvertiseData;
import android.bluetooth.le.AdvertiseSettings;
import android.bluetooth.le.BluetoothLeAdvertiser;
import android.content.BroadcastReceiver;
import android.content.Context;
import android.content.Intent;
import android.content.IntentFilter;
import android.os.Build;
import android.os.Handler;
import android.os.Looper;
import android.os.ParcelUuid;

import java.nio.charset.StandardCharsets;
import java.util.ArrayDeque;
import java.util.Arrays;
import java.util.HashMap;
import java.util.Locale;
import java.util.Map;
import java.util.UUID;

/**
 * Makes this phone a Bluetooth Low Energy keyboard + remote + mouse ("HID over GATT").
 *
 * The phone advertises the standard HID service, so the projector's own
 * "Bluetooth accessories / Pair accessory" scan lists it like a real remote.
 * The projector connects, pairs, reads our report map, subscribes, and from then on
 * every notification we send is a key press on the projector.
 *
 * All state is touched only on the main thread (Bluetooth callbacks are posted there).
 */
@SuppressLint("MissingPermission") // permissions are checked by RemoteActivity before start()
@android.annotation.TargetApi(26)
final class HidPeripheral implements RemoteLink {

    interface Listener {
        void onStatus(String status, boolean ready);
        void onLog(String line);
        /** Setup only: a projector has paired with us and subscribed, so it can be saved. */
        default void onPaired(BluetoothDevice projector) {}
        /** A projector (or, in setup, the new one) became the host. */
        default void onHost(BluetoothDevice projector) {}
        /**
         * Setup only: a device that was ALREADY paired with this phone connected but is not
         * using the remote (seen: a projector whose old pairing is still remembered). The screen
         * asks whether it is the projector.
         */
        default void onCandidate(BluetoothDevice device) {}
        /**
         * Setup only: the projector paired with the phone but never used the remote (seen
         * 2026-12-06: the A32 Pro paired the "classic" way, as with a phone, then dropped the
         * link after 7 s without reading anything).
         */
        default void onPairedButUnused(BluetoothDevice device) {}
    }

    private static UUID u16(int v) {
        return UUID.fromString(String.format(Locale.US, "0000%04x-0000-1000-8000-00805f9b34fb", v));
    }

    private static final UUID SVC_HID = u16(0x1812);
    private static final UUID SVC_BATTERY = u16(0x180F);
    private static final UUID SVC_DEVICE_INFO = u16(0x180A);
    private static final UUID CH_HID_INFO = u16(0x2A4A);
    private static final UUID CH_REPORT_MAP = u16(0x2A4B);
    private static final UUID CH_CONTROL_POINT = u16(0x2A4C);
    private static final UUID CH_REPORT = u16(0x2A4D);
    private static final UUID CH_PROTOCOL_MODE = u16(0x2A4E);
    private static final UUID CH_BATTERY_LEVEL = u16(0x2A19);
    private static final UUID CH_MANUFACTURER = u16(0x2A29);
    private static final UUID CH_MODEL = u16(0x2A24);
    private static final UUID CH_PNP_ID = u16(0x2A50);
    private static final UUID DESC_CCCD = u16(0x2902);
    private static final UUID DESC_REPORT_REF = u16(0x2908);

    private final Context ctx;
    private final Listener listener;
    private final Handler main = new Handler(Looper.getMainLooper());
    private final BluetoothManager manager;

    private BluetoothGattServer server;
    private BluetoothLeAdvertiser advertiser;
    private final ArrayDeque<BluetoothGattService> servicesToAdd = new ArrayDeque<>();
    private final Map<BluetoothGattCharacteristic, byte[]> charValues = new HashMap<>();
    private final Map<BluetoothGattDescriptor, byte[]> descValues = new HashMap<>();
    private BluetoothGattCharacteristic keyboardIn, consumerIn, mouseIn;

    private boolean running;
    private boolean advertising;
    private boolean includeName = true;
    /** Advertise fast right after starting or a disconnect (projector reconnects quickly), calmer after. */
    private boolean calm;
    private final Runnable calmDown = () -> {
        if (this.running && this.advertising && this.host == null && !this.calm) {
            calm = true;
            stopAdvertising();
            startAdvertising();
            log("Still waiting: advertising at a lower rate to save battery.");
        }
    };
    private BluetoothDevice host;
    /**
     * Which devices may be the host: the saved projectors. null while setting up a new one (then
     * the device that pairs with us is taken). Never a device that merely is paired with the phone
     * (a laptop), because the host receives everything typed.
     */
    private java.util.function.Predicate<BluetoothDevice> accept;
    /** The host has read an encrypted characteristic: the link is encrypted, so it is paired. */
    private boolean hostSecure;
    /** Devices with a link to the phone right now (any app's), for the setup candidate check. */
    private final java.util.Set<BluetoothDevice> linked = new java.util.HashSet<>();
    private final Runnable pairCheck = this::updateStatus;
    /** onPairedButUnused was sent for this setup. */
    private boolean unusedReported;
    private final Runnable unusedCheck = () -> {
        if (this.running && this.accept == null && this.host != null && !this.pairedReported && !usesRemote()) reportUnused(this.host);
    };
    private long hostSince, waitingSince;
    private int hostOps;            // GATT requests from the projector on this link (0 = it isn't using us)
    private final Runnable recheck = this::updateStatus;
    private boolean pairedReported;

    // Notifications must go out one at a time: send the next one after onNotificationSent.
    private static final class Out {
        final BluetoothGattCharacteristic ch;
        final byte[] value;
        Out(BluetoothGattCharacteristic ch, byte[] value) { this.ch = ch; this.value = value; }
    }
    private final ArrayDeque<Out> queue = new ArrayDeque<>();
    private boolean sending;
    private int sendSeq;

    // Mouse movement is merged until the link is free, so a fast swipe never builds a backlog.
    private int mouseDx, mouseDy, mouseWheel, mouseButtons;
    private boolean mouseDirty;

    private final BroadcastReceiver bondReceiver = new BroadcastReceiver() {
        @Override public void onReceive(Context c, Intent i) {
            BluetoothDevice d = i.getParcelableExtra(BluetoothDevice.EXTRA_DEVICE);
            int state = i.getIntExtra(BluetoothDevice.EXTRA_BOND_STATE, -1);
            String s = state == BluetoothDevice.BOND_BONDED ? "PAIRED"
                    : state == BluetoothDevice.BOND_BONDING ? "pairing..." : "not paired";
            // Only our projector's pairing is interesting; a laptop nearby trying its luck is not.
            if (host == null) return;
            // The projector may pair under its fixed address while the link shows a private one,
            // so re-check on any bond change while a host is connected.
            if (host.equals(d)) log("Bond with " + name(d) + ": " + s);
            else if (state == BluetoothDevice.BOND_BONDED) log("Bond saved for " + name(d) + " (" + d.getAddress() + ")");
            updateStatus();
        }
    };

    HidPeripheral(Context ctx, Listener listener) {
        this.ctx = ctx.getApplicationContext();
        this.listener = listener;
        this.manager = (BluetoothManager) ctx.getSystemService(Context.BLUETOOTH_SERVICE);
    }

    @Override public boolean isRunning() { return running; }

    @Override public boolean isConnected() { return host != null; }

    boolean isSetup() { return accept == null; }

    /** Setup is done: from now on only saved projectors count. */
    void lockTo(java.util.function.Predicate<BluetoothDevice> saved) { accept = saved; }

    /**
     * Setup: the person confirmed that this already-paired, connected device is their projector.
     */
    void adopt(BluetoothDevice device) {
        if (!running || accept != null || host != null) return;
        takeHost(device);
        hostSecure = device.getBondState() == BluetoothDevice.BOND_BONDED;
        updateStatus();
        if (!pairedReported) {
            pairedReported = true;
            listener.onPaired(device);
        }
    }

    /**
     * Returns null on success, or a reason it can't start.
     * @param saved which devices are saved projectors, or null to pair a new one
     */
    String start(java.util.function.Predicate<BluetoothDevice> saved) {
        if (running) return null;
        accept = saved;
        linked.clear();
        unusedReported = false;
        pairedReported = false;
        calm = false;
        BluetoothAdapter adapter = manager == null ? null : manager.getAdapter();
        if (adapter == null) return "This phone has no Bluetooth.";
        if (!adapter.isEnabled()) return "Bluetooth is off. Turn it on and try again.";
        advertiser = adapter.getBluetoothLeAdvertiser();
        if (advertiser == null) {
            return "This phone cannot act as a Bluetooth accessory (no BLE peripheral mode). "
                    + "Try another phone.";
        }
        server = manager.openGattServer(ctx, gattCallback);
        if (server == null) return "Could not open the Bluetooth GATT server.";

        IntentFilter f = new IntentFilter(BluetoothDevice.ACTION_BOND_STATE_CHANGED);
        if (Build.VERSION.SDK_INT >= 33) ctx.registerReceiver(bondReceiver, f, Context.RECEIVER_EXPORTED);
        else ctx.registerReceiver(bondReceiver, f);

        running = true;
        includeName = true;
        charValues.clear();
        descValues.clear();
        servicesToAdd.clear();
        servicesToAdd.add(buildDeviceInfoService());
        servicesToAdd.add(buildBatteryService());
        servicesToAdd.add(buildHidService());
        log("Phone: " + Build.MANUFACTURER + " " + Build.MODEL + ", Android " + Build.VERSION.RELEASE);
        log("Bluetooth name: " + adapter.getName());
        listener.onStatus("Setting up...", false);
        addNextService();
        return null;
    }

    @Override public void stop() {
        if (!running) return;
        running = false;
        main.removeCallbacks(recheck);
        main.removeCallbacks(calmDown);
        main.removeCallbacks(pairCheck);
        main.removeCallbacks(unusedCheck);
        linked.clear();
        stopAdvertising();
        if (server != null) {
            if (host != null) server.cancelConnection(host);
            server.close();
            server = null;
        }
        try { ctx.unregisterReceiver(bondReceiver); } catch (IllegalArgumentException ignored) {}
        host = null;
        queue.clear();
        sending = false;
        log("Stopped.");
        listener.onStatus("Stopped", false);
    }

    // ------------------------------------------------------------------ sending keys

    @Override public void keyDown(int usage, int modifiers) {
        enqueue(keyboardIn, new byte[]{(byte) modifiers, 0, (byte) usage, 0, 0, 0, 0, 0});
    }

    @Override public void keyUp() {
        enqueue(keyboardIn, new byte[8]);
    }

    @Override public void consumerDown(int usage) {
        enqueue(consumerIn, new byte[]{(byte) (usage & 0xFF), (byte) ((usage >> 8) & 0xFF)});
    }

    @Override public void consumerUp() {
        enqueue(consumerIn, new byte[2]);
    }

    @Override public void mouseMove(int dx, int dy) {
        mouseDx += dx;
        mouseDy += dy;
        mouseDirty = true;
        pump();
    }

    @Override public void mouseScroll(int wheel) {
        mouseWheel += wheel;
        mouseDirty = true;
        pump();
    }

    /** Button changes are queued as their own reports so a quick tap's down+up is never merged away. */
    @Override public void mouseButton(boolean down) {
        mouseButtons = down ? 1 : 0;
        enqueue(mouseIn, new byte[]{(byte) mouseButtons, 0, 0, 0});
    }

    private void enqueue(BluetoothGattCharacteristic ch, byte[] value) {
        if (host == null || server == null || ch == null) return; // the screen tells the user
        queue.add(new Out(ch, value));
        pump();
    }

    private void pump() {
        if (sending || host == null || server == null) return;
        Out out = queue.poll();
        if (out == null && mouseDirty && mouseIn != null) out = takeMouseReport();
        if (out == null) return;

        sending = true;
        final int seq = ++sendSeq;
        charValues.put(out.ch, out.value);
        boolean ok;
        if (Build.VERSION.SDK_INT >= 33) {
            ok = server.notifyCharacteristicChanged(host, out.ch, false, out.value)
                    == BluetoothStatusCodes.SUCCESS;
        } else {
            out.ch.setValue(out.value);
            ok = server.notifyCharacteristicChanged(host, out.ch, false);
        }
        if (!ok) {
            // Link busy: put it back and retry shortly.
            queue.addFirst(out);
            sending = false;
            main.postDelayed(this::pump, 15);
            return;
        }
        // Some phones never call onNotificationSent; don't let that freeze the remote.
        main.postDelayed(() -> {
            if (sending && sendSeq == seq) { sending = false; pump(); }
        }, 120);
    }

    private Out takeMouseReport() {
        int dx = clamp(mouseDx), dy = clamp(mouseDy), w = clamp(mouseWheel);
        mouseDx -= dx;
        mouseDy -= dy;
        mouseWheel -= w;
        mouseDirty = mouseDx != 0 || mouseDy != 0 || mouseWheel != 0;
        return new Out(mouseIn, new byte[]{(byte) mouseButtons, (byte) dx, (byte) dy, (byte) w});
    }

    private static int clamp(int v) { return Math.max(-127, Math.min(127, v)); }

    // ------------------------------------------------------------------ GATT services

    private BluetoothGattService buildHidService() {
        BluetoothGattService s = new BluetoothGattService(SVC_HID, BluetoothGattService.SERVICE_TYPE_PRIMARY);

        // HID Information: HID 1.11, no country, "normally connectable".
        s.addCharacteristic(readOnly(CH_HID_INFO, new byte[]{0x11, 0x01, 0x00, 0x02}));
        s.addCharacteristic(readOnly(CH_REPORT_MAP, Hid.REPORT_MAP));

        BluetoothGattCharacteristic protocol = new BluetoothGattCharacteristic(CH_PROTOCOL_MODE,
                BluetoothGattCharacteristic.PROPERTY_READ | BluetoothGattCharacteristic.PROPERTY_WRITE_NO_RESPONSE,
                BluetoothGattCharacteristic.PERMISSION_READ_ENCRYPTED | BluetoothGattCharacteristic.PERMISSION_WRITE_ENCRYPTED);
        charValues.put(protocol, new byte[]{0x01}); // report protocol
        s.addCharacteristic(protocol);

        BluetoothGattCharacteristic control = new BluetoothGattCharacteristic(CH_CONTROL_POINT,
                BluetoothGattCharacteristic.PROPERTY_WRITE_NO_RESPONSE,
                BluetoothGattCharacteristic.PERMISSION_WRITE_ENCRYPTED);
        s.addCharacteristic(control);

        keyboardIn = inputReport(Hid.ID_KEYBOARD, 8);
        consumerIn = inputReport(Hid.ID_CONSUMER, 2);
        mouseIn = inputReport(Hid.ID_MOUSE, 4);
        s.addCharacteristic(keyboardIn);
        s.addCharacteristic(consumerIn);
        s.addCharacteristic(mouseIn);
        return s;
    }

    private BluetoothGattCharacteristic inputReport(int reportId, int size) {
        BluetoothGattCharacteristic c = new BluetoothGattCharacteristic(CH_REPORT,
                BluetoothGattCharacteristic.PROPERTY_READ | BluetoothGattCharacteristic.PROPERTY_NOTIFY,
                BluetoothGattCharacteristic.PERMISSION_READ_ENCRYPTED);
        charValues.put(c, new byte[size]);

        BluetoothGattDescriptor cccd = new BluetoothGattDescriptor(DESC_CCCD,
                BluetoothGattDescriptor.PERMISSION_READ | BluetoothGattDescriptor.PERMISSION_WRITE);
        descValues.put(cccd, new byte[]{0x00, 0x00});
        c.addDescriptor(cccd);

        BluetoothGattDescriptor ref = new BluetoothGattDescriptor(DESC_REPORT_REF,
                BluetoothGattDescriptor.PERMISSION_READ_ENCRYPTED);
        descValues.put(ref, new byte[]{(byte) reportId, 0x01}); // input report
        c.addDescriptor(ref);
        return c;
    }

    private BluetoothGattService buildBatteryService() {
        BluetoothGattService s = new BluetoothGattService(SVC_BATTERY, BluetoothGattService.SERVICE_TYPE_PRIMARY);
        BluetoothGattCharacteristic level = new BluetoothGattCharacteristic(CH_BATTERY_LEVEL,
                BluetoothGattCharacteristic.PROPERTY_READ | BluetoothGattCharacteristic.PROPERTY_NOTIFY,
                BluetoothGattCharacteristic.PERMISSION_READ_ENCRYPTED);
        charValues.put(level, new byte[]{100});
        BluetoothGattDescriptor cccd = new BluetoothGattDescriptor(DESC_CCCD,
                BluetoothGattDescriptor.PERMISSION_READ | BluetoothGattDescriptor.PERMISSION_WRITE);
        descValues.put(cccd, new byte[]{0x00, 0x00});
        level.addDescriptor(cccd);
        s.addCharacteristic(level);
        return s;
    }

    private BluetoothGattService buildDeviceInfoService() {
        BluetoothGattService s = new BluetoothGattService(SVC_DEVICE_INFO, BluetoothGattService.SERVICE_TYPE_PRIMARY);
        s.addCharacteristic(readOnlyOpen(CH_MANUFACTURER, "AUN".getBytes(StandardCharsets.UTF_8)));
        s.addCharacteristic(readOnlyOpen(CH_MODEL, "AUN Remote".getBytes(StandardCharsets.UTF_8)));
        // PnP ID: vendor id source = USB-IF, a generic vendor/product, version 1.0.
        s.addCharacteristic(readOnlyOpen(CH_PNP_ID, new byte[]{0x02, 0x6B, 0x1D, 0x46, 0x02, 0x00, 0x01}));
        return s;
    }

    private BluetoothGattCharacteristic readOnly(UUID uuid, byte[] value) {
        BluetoothGattCharacteristic c = new BluetoothGattCharacteristic(uuid,
                BluetoothGattCharacteristic.PROPERTY_READ, BluetoothGattCharacteristic.PERMISSION_READ_ENCRYPTED);
        charValues.put(c, value);
        return c;
    }

    private BluetoothGattCharacteristic readOnlyOpen(UUID uuid, byte[] value) {
        BluetoothGattCharacteristic c = new BluetoothGattCharacteristic(uuid,
                BluetoothGattCharacteristic.PROPERTY_READ, BluetoothGattCharacteristic.PERMISSION_READ);
        charValues.put(c, value);
        return c;
    }

    private void addNextService() {
        if (!running || server == null) return;
        BluetoothGattService next = servicesToAdd.poll();
        if (next == null) {
            log("Services ready.");
            startAdvertising();
            return;
        }
        if (!server.addService(next)) {
            log("Could not add service " + next.getUuid());
            listener.onStatus("Failed to set up Bluetooth services on this phone.", false);
        }
    }

    /**
     * "Connect now" while waiting: restart advertising so the projector notices us again.
     *
     * 0.5.0 also asked the phone to call the projector itself (GattServer.connect autoConnect).
     * The owner's log showed every such link dying after exactly 30 s, with the projector never
     * touching the remote service and no key working: the projector's remote part never took
     * the call. Only the projector reconnecting to us works, so we only advertise and wait.
     */
    void nudge() {
        if (!running || host != null) return;
        calm = false;
        stopAdvertising();
        startAdvertising();
        log("Advertising again so the projector can reconnect.");
    }

    // ------------------------------------------------------------------ advertising

    private void startAdvertising() {
        if (!running || advertising || advertiser == null || host != null) return;
        AdvertiseSettings settings = new AdvertiseSettings.Builder()
                .setAdvertiseMode(calm ? AdvertiseSettings.ADVERTISE_MODE_BALANCED
                        : AdvertiseSettings.ADVERTISE_MODE_LOW_LATENCY)
                .setTxPowerLevel(calm ? AdvertiseSettings.ADVERTISE_TX_POWER_MEDIUM
                        : AdvertiseSettings.ADVERTISE_TX_POWER_HIGH)
                .setConnectable(true)
                .setTimeout(0)
                .build();
        AdvertiseData data = new AdvertiseData.Builder()
                .setIncludeDeviceName(false)
                .setIncludeTxPowerLevel(false)
                .addServiceUuid(new ParcelUuid(SVC_HID))
                .build();
        AdvertiseData scanResponse = new AdvertiseData.Builder()
                .setIncludeDeviceName(includeName)
                .build();
        advertising = true;
        advertiser.startAdvertising(settings, data, scanResponse, advertiseCallback);
    }

    private void stopAdvertising() {
        if (advertising && advertiser != null) {
            try { advertiser.stopAdvertising(advertiseCallback); } catch (Exception ignored) {}
        }
        advertising = false;
    }

    private final AdvertiseCallback advertiseCallback = new AdvertiseCallback() {
        @Override public void onStartSuccess(AdvertiseSettings s) {
            main.post(() -> {
                log("Visible to the projector (advertising as a keyboard/remote"
                        + (includeName ? ", with name" : ", name too long so hidden") + ").");
                if (!calm) {
                    waitingSince = System.currentTimeMillis();
                    main.removeCallbacks(recheck);
                    main.postDelayed(recheck, 15_500);
                    main.removeCallbacks(calmDown);
                    main.postDelayed(calmDown, 60_000);
                }
                updateStatus();
            });
        }

        @Override public void onStartFailure(int code) {
            main.post(() -> {
                advertising = false;
                if (code == ADVERTISE_FAILED_DATA_TOO_LARGE && includeName) {
                    log("Phone's Bluetooth name is too long to broadcast; retrying without it.");
                    includeName = false;
                    startAdvertising();
                    return;
                }
                if (code == ADVERTISE_FAILED_ALREADY_STARTED) { advertising = true; return; }
                log("Advertising failed, code " + code);
                listener.onStatus("This phone refused to advertise (code " + code + ").", false);
            });
        }
    };

    // ------------------------------------------------------------------ GATT server callbacks

    private final BluetoothGattServerCallback gattCallback = new BluetoothGattServerCallback() {
        @Override public void onServiceAdded(int status, BluetoothGattService service) {
            main.post(() -> {
                if (status != BluetoothGatt.GATT_SUCCESS) log("Service add status " + status);
                addNextService();
            });
        }

        @Override public void onConnectionStateChange(BluetoothDevice device, int status, int newState) {
            main.post(() -> {
                if (!running) return;
                if (newState == BluetoothProfile.STATE_CONNECTED) {
                    linked.add(device);
                    if (host != null) return;
                    boolean bonded = device.getBondState() == BluetoothDevice.BOND_BONDED;
                    if (accept != null && accept.test(device)) {
                        takeHost(device); // one of the saved projectors
                    } else if (!bonded) {
                        if (accept == null) {
                            takeHost(device); // setup: a new projector pairing with us
                        } else {
                            // Not our projector (seen: a laptop nearby trying to pair). Turn it away
                            // before the phone pops up a pairing request.
                            log("Ignored " + name(device) + " (not your projector)");
                            if (server != null) server.cancelConnection(device);
                        }
                    } else if (accept == null && mayBeProjector(device)) {
                        // Setup, and an already-paired device connected. If it is the projector
                        // (paired before and still remembered) it will not pair again; if it doesn't
                        // start using the remote by itself, ask whether it is the projector.
                        main.postDelayed(() -> {
                            if (running && accept == null && host == null && linked.contains(device)) {
                                log("Already paired with this phone and connected: " + name(device));
                                listener.onCandidate(device);
                            }
                        }, 4000);
                    }
                    // Other already-paired devices (a watch, earbuds...) also connect to the phone
                    // over BLE. They're left alone; see promote() for who may become the host.
                } else if (newState == BluetoothProfile.STATE_DISCONNECTED) {
                    linked.remove(device);
                    if (device.equals(host)) {
                        long secs = (System.currentTimeMillis() - hostSince) / 1000;
                        log("Disconnected: " + name(device) + " after " + secs + " s (status " + status + ")"
                                + (hostOps == 0 ? ", without ever using the remote" : ""));
                        boolean unused = accept == null && !pairedReported && !usesRemote()
                                && device.getBondState() == BluetoothDevice.BOND_BONDED;
                        host = null;
                        hostSecure = false;
                        main.removeCallbacks(pairCheck);
                        main.removeCallbacks(unusedCheck);
                        if (unused) reportUnused(device);
                        queue.clear();
                        sending = false;
                        calm = false;
                        startAdvertising();
                    }
                }
                updateStatus();
            });
        }

        @Override public void onCharacteristicReadRequest(BluetoothDevice device, int requestId, int offset,
                                                          BluetoothGattCharacteristic ch) {
            main.post(() -> {
                if (server == null) return;
                if (SVC_HID.equals(ch.getService().getUuid())) promote(device);
                if (offset == 0 && device.equals(host)) log("Projector read " + label(ch.getUuid()));
                respond(device, requestId, offset, charValues.get(ch));
                if (device.equals(host)) {
                    hostOps++;
                    // Android only passes a read of an encrypted characteristic to us once the link
                    // is encrypted, i.e. the projector is paired with us.
                    if (!hostSecure && isEncrypted(ch)) {
                        hostSecure = true;
                        log("Link is encrypted (paired).");
                    }
                    updateStatus();
                }
            });
        }

        @Override public void onDescriptorReadRequest(BluetoothDevice device, int requestId, int offset,
                                                      BluetoothGattDescriptor d) {
            main.post(() -> {
                if (server == null) return;
                respond(device, requestId, offset, descValues.get(d));
                if (device.equals(host) && DESC_REPORT_REF.equals(d.getUuid()) && !hostSecure) {
                    hostSecure = true; // report references are readable only on an encrypted link
                    updateStatus();
                }
            });
        }

        @Override public void onCharacteristicWriteRequest(BluetoothDevice device, int requestId,
                                                           BluetoothGattCharacteristic ch, boolean prepared,
                                                           boolean responseNeeded, int offset, byte[] value) {
            main.post(() -> {
                if (server == null) return;
                if (CH_PROTOCOL_MODE.equals(ch.getUuid())) {
                    charValues.put(ch, value);
                    log("Projector set protocol mode " + hex(value));
                } else if (CH_CONTROL_POINT.equals(ch.getUuid())) {
                    log("Projector control point " + hex(value) + (value != null && value.length > 0 && value[0] == 0 ? " (suspend)" : " (wake)"));
                }
                if (responseNeeded) server.sendResponse(device, requestId, BluetoothGatt.GATT_SUCCESS, 0, null);
            });
        }

        @Override public void onDescriptorWriteRequest(BluetoothDevice device, int requestId,
                                                       BluetoothGattDescriptor d, boolean prepared,
                                                       boolean responseNeeded, int offset, byte[] value) {
            main.post(() -> {
                if (server == null) return;
                if (SVC_HID.equals(d.getCharacteristic().getService().getUuid())) promote(device);
                if (device.equals(host)) hostOps++;
                if (device.equals(host) && DESC_REPORT_REF.equals(d.getUuid())) hostSecure = true;
                descValues.put(d, value);
                if (DESC_CCCD.equals(d.getUuid())) {
                    BluetoothGattCharacteristic ch = d.getCharacteristic();
                    boolean on = value != null && value.length > 0 && (value[0] & 0x01) != 0;
                    log("Projector " + (on ? "subscribed to " : "unsubscribed from ") + which(ch));
                    updateStatus();
                }
                if (responseNeeded) server.sendResponse(device, requestId, BluetoothGatt.GATT_SUCCESS, 0, null);
            });
        }

        @Override public void onNotificationSent(BluetoothDevice device, int status) {
            main.post(() -> {
                if (status != BluetoothGatt.GATT_SUCCESS) log("Send status " + status);
                sending = false;
                pump();
            });
        }

        @Override public void onMtuChanged(BluetoothDevice device, int mtu) {
            main.post(() -> log("MTU " + mtu));
        }
    };

    private void takeHost(BluetoothDevice device) {
        host = device;
        hostSince = System.currentTimeMillis();
        hostOps = 0;
        hostSecure = false;
        log("Connected: " + name(device) + " (" + device.getAddress() + ")");
        if (accept != null) listener.onHost(device);
        stopAdvertising();
        // Tells Android this app wants the link kept open.
        if (server != null) server.connect(device, false);
    }

    /**
     * A device that starts using the remote service becomes the host. During setup that is the new
     * projector. Once a projector is saved, ONLY that exact address is accepted: another device
     * already paired with the phone (a laptop, say) must never receive the keys, which include
     * anything typed, passwords too. Bonded devices report their fixed identity address, so the
     * saved projector always matches.
     */
    private void promote(BluetoothDevice device) {
        if (host != null) return;
        if (accept != null && !accept.test(device)) return;
        takeHost(device);
        updateStatus();
    }

    private void respond(BluetoothDevice device, int requestId, int offset, byte[] value) {
        if (value == null) value = new byte[0];
        if (offset > value.length) {
            server.sendResponse(device, requestId, BluetoothGatt.GATT_INVALID_OFFSET, offset, null);
            return;
        }
        server.sendResponse(device, requestId, BluetoothGatt.GATT_SUCCESS, offset,
                Arrays.copyOfRange(value, offset, value.length));
    }

    // ------------------------------------------------------------------ status + helpers

    private void updateStatus() {
        if (!running) return;
        if (host == null) {
            if (!advertising) listener.onStatus("Starting\u2026", false);
            else if (accept == null) listener.onStatus("Waiting \u2014 choose \"AUN Remote\" on the projector", false);
            else if (System.currentTimeMillis() - waitingSince < 15_000) listener.onStatus("Waiting for the projector\u2026", false);
            else listener.onStatus("Not connected \u2014 on the projector, open Bluetooth and select \"AUN Remote\"", false);
            return;
        }
        boolean bonded = host.getBondState() == BluetoothDevice.BOND_BONDED;
        if (accept == null) {
            // Setup: a pairing only counts once the projector USES the remote (it subscribes to
            // the keys, or reads the remote's encrypted data). Being paired is not enough: a
            // projector can pair with the phone as with a phone and never use it as a remote.
            if (usesRemote()) {
                listener.onStatus("Connected", true);
                if (!pairedReported) {
                    pairedReported = true;
                    main.removeCallbacks(unusedCheck);
                    listener.onPaired(host);
                }
            } else if (bonded || hostSecure) {
                listener.onStatus("Paired. Waiting for the projector to start using the remote…", false);
                main.removeCallbacks(unusedCheck);
                main.postDelayed(unusedCheck, 8000);
            } else {
                listener.onStatus("Pairing with “" + name(host) + "” — accept only if that is your projector", false);
            }
            return;
        }
        // A saved projector reconnecting. Some don't rewrite the subscription (they remember it);
        // keys still work.
        if (bonded || hostSecure) {
            listener.onStatus("Connected", true);
        } else {
            listener.onStatus("Pairing with \u201c" + name(host) + "\u201d \u2014 accept only if that is your projector", false);
        }
    }

    /** The host is using the remote: subscribed to keys, or read the remote's encrypted data. */
    private boolean usesRemote() {
        return hostSecure || isSubscribed(keyboardIn) || isSubscribed(consumerIn) || isSubscribed(mouseIn);
    }

    private void reportUnused(BluetoothDevice device) {
        if (unusedReported) return;
        unusedReported = true;
        log("The projector paired but never used the remote over Bluetooth LE.");
        listener.onPairedButUnused(device);
    }

    private static boolean isEncrypted(BluetoothGattCharacteristic ch) {
        return (ch.getPermissions() & BluetoothGattCharacteristic.PERMISSION_READ_ENCRYPTED) != 0;
    }

    /** Phones, watches and headsets are never projectors; anything else might be. */
    private static boolean mayBeProjector(BluetoothDevice d) {
        try {
            android.bluetooth.BluetoothClass c = d.getBluetoothClass();
            if (c == null) return true;
            int major = c.getMajorDeviceClass();
            if (major == android.bluetooth.BluetoothClass.Device.Major.PHONE
                    || major == android.bluetooth.BluetoothClass.Device.Major.WEARABLE
                    || major == android.bluetooth.BluetoothClass.Device.Major.HEALTH) return false;
            int dev = c.getDeviceClass();
            return dev != android.bluetooth.BluetoothClass.Device.AUDIO_VIDEO_HEADPHONES
                    && dev != android.bluetooth.BluetoothClass.Device.AUDIO_VIDEO_WEARABLE_HEADSET
                    && dev != android.bluetooth.BluetoothClass.Device.AUDIO_VIDEO_HANDSFREE;
        } catch (SecurityException e) {
            return true;
        }
    }

    private boolean isSubscribed(BluetoothGattCharacteristic ch) {
        if (ch == null) return false;
        BluetoothGattDescriptor d = ch.getDescriptor(DESC_CCCD);
        byte[] v = d == null ? null : descValues.get(d);
        return v != null && v.length > 0 && (v[0] & 0x01) != 0;
    }

    private String which(BluetoothGattCharacteristic ch) {
        if (ch == keyboardIn) return "keyboard";
        if (ch == consumerIn) return "remote keys (volume/back/home)";
        if (ch == mouseIn) return "mouse";
        if (ch != null && CH_BATTERY_LEVEL.equals(ch.getUuid())) return "battery";
        return "report";
    }

    private static String label(UUID u) {
        if (CH_REPORT_MAP.equals(u)) return "report map";
        if (CH_HID_INFO.equals(u)) return "HID info";
        if (CH_REPORT.equals(u)) return "a report";
        if (CH_PROTOCOL_MODE.equals(u)) return "protocol mode";
        if (CH_BATTERY_LEVEL.equals(u)) return "battery level";
        if (CH_PNP_ID.equals(u)) return "PnP ID";
        if (CH_MANUFACTURER.equals(u)) return "manufacturer";
        if (CH_MODEL.equals(u)) return "model";
        return u.toString().substring(4, 8);
    }

    private static String name(BluetoothDevice d) {
        if (d == null) return "?";
        String n = null;
        try { n = d.getName(); } catch (SecurityException ignored) {}
        return n == null || n.isEmpty() ? d.getAddress() : n;
    }

    private static String hex(byte[] v) {
        if (v == null) return "null";
        StringBuilder b = new StringBuilder();
        for (byte x : v) b.append(String.format(Locale.US, "%02X ", x));
        return b.toString().trim();
    }

    private void log(String line) {
        listener.onLog(line);
    }
}
