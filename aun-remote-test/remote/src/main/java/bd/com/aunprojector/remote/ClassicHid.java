package bd.com.aunprojector.remote;

import android.annotation.SuppressLint;
import android.bluetooth.BluetoothAdapter;
import android.bluetooth.BluetoothDevice;
import android.bluetooth.BluetoothHidDevice;
import android.bluetooth.BluetoothHidDeviceAppSdpSettings;
import android.bluetooth.BluetoothProfile;
import android.content.Context;
import android.os.Build;
import android.os.Handler;
import android.os.Looper;

import java.util.concurrent.Executor;

/**
 * Classic Bluetooth keyboard mode (Android 9+ "HID device" profile).
 *
 * The phone is already PAIRED with the projector (through the projector's Bluetooth
 * speaker app), so nobody has to find anybody: the phone calls the projector directly
 * and offers itself as a keyboard + remote + mouse. If the projector's Bluetooth has the
 * keyboard (HID host) part, it accepts and the keys work. If that part is missing, the
 * log shows the connection being refused straight away.
 */
@SuppressLint("MissingPermission") // permissions are checked by RemoteActivity before start()
@android.annotation.TargetApi(26)
final class ClassicHid implements RemoteLink {

    private final Context ctx;
    private final HidPeripheral.Listener listener;
    private final Handler main = new Handler(Looper.getMainLooper());
    private final Executor onMain = main::post;

    private BluetoothAdapter adapter;
    private BluetoothHidDevice hid;
    private BluetoothDevice target;
    private BluetoothDevice connected;
    private boolean running;
    private int attempts;
    private int retries;            // automatic reconnects since the last good connection
    private final Runnable reconnect = this::autoReconnect;
    private final Runnable reregister = this::register;

    ClassicHid(Context ctx, HidPeripheral.Listener listener) {
        this.ctx = ctx.getApplicationContext();
        this.listener = listener;
    }

    @Override public boolean isRunning() { return running; }

    @Override public boolean isConnected() { return connected != null; }

    /** Returns null on success, or a reason it can't start. */
    String start(BluetoothAdapter adapter, BluetoothDevice target) {
        if (running) return null;
        if (Build.VERSION.SDK_INT < 28) return "Classic keyboard mode needs Android 9 or newer on the phone.";
        this.adapter = adapter;
        this.target = target;
        this.attempts = 0;
        this.retries = 0;
        if (!adapter.getProfileProxy(ctx, profileListener, BluetoothProfile.HID_DEVICE)) {
            return "This phone does not offer Bluetooth keyboard (HID device) mode.";
        }
        running = true;
        log("Classic mode: phone " + Build.MANUFACTURER + " " + Build.MODEL + ", Android " + Build.VERSION.RELEASE);
        log("Target: " + name(target) + " (" + target.getAddress() + "), bond="
                + (target.getBondState() == BluetoothDevice.BOND_BONDED ? "paired" : "NOT paired"));
        listener.onStatus("Starting…", false);
        return null;
    }

    @Override public void stop() {
        if (!running) return;
        running = false;
        main.removeCallbacks(reconnect);
        main.removeCallbacks(reregister);
        if (hid != null) {
            if (connected != null) hid.disconnect(connected);
            hid.unregisterApp();
            adapter.closeProfileProxy(BluetoothProfile.HID_DEVICE, hid);
            hid = null;
        }
        connected = null;
        log("Stopped.");
        listener.onStatus("Stopped", false);
    }

    private final BluetoothProfile.ServiceListener profileListener = new BluetoothProfile.ServiceListener() {
        @Override public void onServiceConnected(int profile, BluetoothProfile proxy) {
            if (!running) {
                adapter.closeProfileProxy(BluetoothProfile.HID_DEVICE, proxy);
                return;
            }
            hid = (BluetoothHidDevice) proxy;
            register();
        }

        @Override public void onServiceDisconnected(int profile) {
            hid = null;
            if (running) log("Phone's keyboard service went away.");
        }
    };

    private void register() {
        if (!running || hid == null) return;
        {
            BluetoothHidDeviceAppSdpSettings sdp = new BluetoothHidDeviceAppSdpSettings(
                    "AUN Remote", "AUN projector remote", "AUN",
                    BluetoothHidDevice.SUBCLASS1_COMBO, Hid.REPORT_MAP);
            boolean ok = hid.registerApp(sdp, null, null, onMain, callback);
            log(ok ? "Registered as a Bluetooth keyboard on this phone..." : "Phone refused to register the keyboard (another keyboard app may be active — close it).");
            if (!ok) listener.onStatus("Phone refused keyboard mode. Close other Bluetooth keyboard apps and retry.", false);
        }
    }

    private final BluetoothHidDevice.Callback callback = new BluetoothHidDevice.Callback() {
        @Override public void onAppStatusChanged(BluetoothDevice plugged, boolean registered) {
            log("Keyboard " + (registered ? "ready on phone" : "unregistered")
                    + (plugged != null ? ", last host " + name(plugged) : ""));
            if (!running) return;
            if (registered) {
                connectNow();
            } else {
                // Android took the keyboard role away (should not happen while the service runs): take it back.
                connected = null;
                main.removeCallbacks(reregister);
                main.postDelayed(reregister, 2000);
            }
        }

        @Override public void onConnectionStateChanged(BluetoothDevice device, int state) {
            String s = state == BluetoothProfile.STATE_CONNECTED ? "CONNECTED"
                    : state == BluetoothProfile.STATE_CONNECTING ? "connecting..."
                    : state == BluetoothProfile.STATE_DISCONNECTING ? "disconnecting" : "disconnected";
            log("Keyboard link with " + name(device) + ": " + s);
            if (state == BluetoothProfile.STATE_CONNECTED) {
                connected = device;
                retries = 0;
                main.removeCallbacks(reconnect);
                listener.onStatus("Connected", true);
            } else if (state == BluetoothProfile.STATE_DISCONNECTED) {
                if (device.equals(connected)) connected = null;
                if (running) scheduleReconnect();
            }
        }

        @Override public void onGetReport(BluetoothDevice device, byte type, byte id, int bufferSize) {
            int size = id == Hid.ID_KEYBOARD ? 8 : id == Hid.ID_CONSUMER ? 2 : 4;
            if (hid != null) hid.replyReport(device, type, id, new byte[size]);
        }

        @Override public void onSetReport(BluetoothDevice device, byte type, byte id, byte[] data) {
            if (hid != null) hid.reportError(device, BluetoothHidDevice.ERROR_RSP_SUCCESS);
        }

        @Override public void onSetProtocol(BluetoothDevice device, byte protocol) {
            log("Projector set protocol " + protocol + (protocol == 1 ? " (report)" : " (boot)"));
        }

        @Override public void onVirtualCableUnplug(BluetoothDevice device) {
            log("Projector unplugged the keyboard (virtual cable).");
        }
    };

    /** Projector off, out of range or asleep: keep trying quietly, slowing down to every 30 s. */
    private void scheduleReconnect() {
        main.removeCallbacks(reconnect);
        long delay = Math.min(30_000L, 3_000L << Math.min(retries, 4));
        retries++;
        listener.onStatus("Not connected — trying again in " + (delay / 1000) + " s. Is the projector on?", false);
        main.postDelayed(reconnect, delay);
    }

    private void autoReconnect() {
        if (running && connected == null) connectNow();
    }

    /** Called by the "Try again" button too. */
    void connectNow() {
        main.removeCallbacks(reconnect);
        if (hid == null || target == null) return;
        if (connected != null) return;
        attempts++;
        boolean ok = hid.connect(target);
        log("Attempt " + attempts + ": asking " + name(target) + " to accept a keyboard... "
                + (ok ? "request sent" : "phone refused to send it"));
        listener.onStatus("Connecting…", false);
    }

    // ------------------------------------------------------------------ sending

    private void send(int id, byte[] data) {
        if (hid == null || connected == null) return; // the screen tells the user
        if (!hid.sendReport(connected, id, data)) log("Send failed (report " + id + ")");
    }

    @Override public void keyDown(int usage, int modifiers) {
        send(Hid.ID_KEYBOARD, new byte[]{(byte) modifiers, 0, (byte) usage, 0, 0, 0, 0, 0});
    }

    @Override public void keyUp() { send(Hid.ID_KEYBOARD, new byte[8]); }

    @Override public void consumerDown(int usage) {
        send(Hid.ID_CONSUMER, new byte[]{(byte) (usage & 0xFF), (byte) ((usage >> 8) & 0xFF)});
    }

    @Override public void consumerUp() { send(Hid.ID_CONSUMER, new byte[2]); }

    private int buttons;

    @Override public void mouseMove(int dx, int dy) {
        while (dx != 0 || dy != 0) {
            int sx = Math.max(-127, Math.min(127, dx)), sy = Math.max(-127, Math.min(127, dy));
            send(Hid.ID_MOUSE, new byte[]{(byte) buttons, (byte) sx, (byte) sy, 0});
            dx -= sx;
            dy -= sy;
        }
    }

    @Override public void mouseScroll(int wheel) {
        send(Hid.ID_MOUSE, new byte[]{(byte) buttons, 0, 0, (byte) Math.max(-127, Math.min(127, wheel))});
    }

    @Override public void mouseButton(boolean down) {
        buttons = down ? 1 : 0;
        send(Hid.ID_MOUSE, new byte[]{(byte) buttons, 0, 0, 0});
    }

    private static String name(BluetoothDevice d) {
        if (d == null) return "?";
        String n = null;
        try { n = d.getName(); } catch (SecurityException ignored) {}
        return n == null || n.isEmpty() ? d.getAddress() : n;
    }

    private void log(String line) { listener.onLog(line); }
}
