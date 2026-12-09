package bd.com.aunprojector.remote;

import android.Manifest;
import android.annotation.SuppressLint;
import android.bluetooth.BluetoothAdapter;
import android.bluetooth.BluetoothDevice;
import android.bluetooth.BluetoothManager;
import android.content.BroadcastReceiver;
import android.content.Context;
import android.content.Intent;
import android.content.IntentFilter;
import android.content.SharedPreferences;
import android.content.pm.PackageManager;
import android.os.Build;
import android.os.Handler;
import android.os.Looper;

import java.text.SimpleDateFormat;
import java.util.ArrayDeque;
import java.util.Date;
import java.util.Locale;

/**
 * App-wide owner of the remote connection, so it survives the screen being locked, the app
 * being switched away from, and the activity being recreated. The screen only attaches to it.
 * Both connection kinds run inside KeepAliveService so locking the phone doesn't drop them.
 *
 * Also owns the things that must happen even with the screen closed:
 *  - Bluetooth switched off / on (airplane mode): drop the dead link, reconnect when it's back
 *  - projector never shows up: give up after 10 minutes instead of draining the battery all day
 *  - pairing left open: cancel after 3 minutes and give the phone its own Bluetooth name back
 */
@SuppressLint("MissingPermission")
@android.annotation.TargetApi(26)
final class Remote implements HidPeripheral.Listener {

    interface Ui {
        void onRemoteStatus(String status, boolean ready);
        void onRemoteLog(String allLines);
        /** A new projector finished pairing during setup and was saved. */
        void onProjectorAdded(Projector p);
        /** Setup stopped without a projector (timed out or Bluetooth went off). */
        void onSetupEnded();
        /** Setup: an already-paired device is connected and may be the projector (ask). */
        void onSetupCandidate(String name);
    }

    /** The remote's own version (the host app has its own). Bump with every change to this module. */
    static final String VERSION = "1.0.2";

    static final String SETUP_NAME = "AUN Remote";
    private static final String PREF_ORIGINAL_NAME = "original_bt_name";
    private static final long SETUP_TIMEOUT_MS = 3 * 60_000L;
    private static final long GIVE_UP_MS = 10 * 60_000L;

    @SuppressLint("StaticFieldLeak") // holds the application context only
    private static Remote instance;

    static Remote get(Context c) {
        if (instance == null) instance = new Remote(c.getApplicationContext());
        return instance;
    }

    /** The remote if it was ever started in this process, else null (never starts Bluetooth). */
    static Remote peek() { return instance; }

    final Context app;
    final HidPeripheral ble;
    final ClassicHid classic;
    RemoteLink active;
    /** The projector being connected to; null while none is chosen or a new one is being paired. */
    Projector current;
    /** Model being paired from the projector's own Bluetooth menu; null when not in setup. */
    private String setupModel;
    /** Bluetooth went off while connected: reconnect to this projector when it comes back on. */
    private Projector resumeAfterBluetooth;
    /**
     * Opened by AUN Care for one projector (see Host): its id (the serial), else null. While set,
     * the link accepts ONLY that projector, and a new pairing is saved under it.
     */
    private String hostKey;

    void setHost(String key) { hostKey = key == null || key.isEmpty() ? null : key; }

    String hostKey() { return hostKey; }

    private final Handler main = new Handler(Looper.getMainLooper());
    private final Runnable giveUp = this::giveUp;
    private final Runnable setupTimeout = this::setupTimedOut;
    private boolean giveUpScheduled;

    private final ArrayDeque<String> lines = new ArrayDeque<>();
    private final SimpleDateFormat time = new SimpleDateFormat("HH:mm:ss", Locale.US);
    private String status = "Stopped";
    private boolean ready;
    private Ui ui;

    private Remote(Context app) {
        this.app = app;
        this.ble = new HidPeripheral(app, this);
        this.classic = new ClassicHid(app, this);
        this.active = ble;
        IntentFilter f = new IntentFilter(BluetoothAdapter.ACTION_STATE_CHANGED);
        if (Build.VERSION.SDK_INT >= 33) app.registerReceiver(bluetoothState, f, Context.RECEIVER_EXPORTED);
        else app.registerReceiver(bluetoothState, f);
    }

    boolean hasLog() { return !lines.isEmpty(); }
    boolean isRunning() { return active.isRunning(); }
    boolean isConnected() { return active.isConnected(); }
    boolean isSetup() { return setupModel != null && (ble.isRunning() || classicTrial); }

    /** Setup ended because the projector paired the wrong way and the classic link failed too. */
    boolean pairedWrongWay() { return wrongWayDevice != null && !isRunning(); }

    /** The projector's name for the "paired the wrong way" instructions. */
    String wrongWayName() {
        if (wrongWayDevice == null) return null;
        String n = nameOf(wrongWayDevice);
        return n == null ? wrongWayDevice.getAddress() : n;
    }

    /** What the projector lists this phone as (its own Bluetooth name). */
    String phoneName() {
        BluetoothAdapter a = adapter();
        try { return a == null ? null : a.getName(); } catch (SecurityException e) { return null; }
    }
    String status() { return status; }

    void attach(Ui ui) {
        this.ui = ui;
        ui.onRemoteStatus(status, ready);
        ui.onRemoteLog(logText());
    }

    void detach(Ui ui) {
        if (this.ui == ui) this.ui = null;
    }

    private BluetoothAdapter adapter() {
        BluetoothManager bm = (BluetoothManager) app.getSystemService(Context.BLUETOOTH_SERVICE);
        return bm == null ? null : bm.getAdapter();
    }

    private boolean canUseBluetooth() {
        return Build.VERSION.SDK_INT < 31
                || app.checkSelfPermission(Manifest.permission.BLUETOOTH_CONNECT) == PackageManager.PERMISSION_GRANTED;
    }

    /** Connects to a saved projector the way its model needs. Returns null or a reason it can't. */
    String connect(BluetoothAdapter adapter, Projector p) {
        stopLinks();
        cancelSetupTimer();
        resumeAfterBluetooth = null;
        current = p;
        setupModel = null;
        wrongWayDevice = null;
        endClassicTrial();
        Projector.setCurrent(app, p);
        String err;
        if (p.mode == Projector.CLASSIC) {
            BluetoothDevice d = bonded(adapter, p.address);
            if (d == null) {
                err = "The phone is no longer paired with " + p.title() + ". Add it again.";
            } else {
                err = classic.start(adapter, d);
                if (err == null) active = classic;
            }
        } else if (!pairedOnPhone(adapter, p)) {
            // Its pairing was deleted on the phone: it can never reconnect. Say so instead of
            // waiting forever (seen 2026-12-06 with a U002 Pro removed from the phone's list).
            err = p.title() + " is no longer paired with this phone. Pair it again.";
        } else {
            // Wait for ANY saved projector, not only this one: whichever reconnects is used.
            err = ble.start(this::isSavedProjector);
            if (err == null) active = ble;
        }
        if (err == null) {
            if (!KeepAliveService.start(app)) onLog("Android didn't allow the background service; keep the app open.");
        } else {
            onStatus(err, false);
            onLog(err);
        }
        return err;
    }

    /** Setup for models whose own Bluetooth menu finds the phone (A32 Pro, U002 Pro). */
    String startBleSetup(String model) {
        stopLinks();
        resumeAfterBluetooth = null;
        current = null;
        candidate = null;
        wrongWayDevice = null;
        endClassicTrial();
        setupModel = model == null ? "Other" : model;
        String err = ble.start(null);
        if (err == null) {
            active = ble;
            KeepAliveService.start(app);
            main.removeCallbacks(setupTimeout);
            main.postDelayed(setupTimeout, SETUP_TIMEOUT_MS);
        } else {
            setupModel = null;
            restoreName();
            onStatus(err, false);
            onLog(err);
        }
        return err;
    }

    void stopAll() {
        setupModel = null;
        candidate = null;
        endClassicTrial();
        cancelSetupTimer();
        stopLinks();
        KeepAliveService.stop(app);
        restoreName();
    }

    private void stopLinks() {
        // With Bluetooth already off, the stack can throw on close; the links are gone either way.
        try { classic.stop(); } catch (RuntimeException e) { onLog("Classic stop: " + e.getMessage()); }
        try { ble.stop(); } catch (RuntimeException e) { onLog("BLE stop: " + e.getMessage()); }
    }

    private void cancelSetupTimer() { main.removeCallbacks(setupTimeout); }

    // ------------------------------------------------------------------ the phone's Bluetooth name

    /**
     * The projector lists the phone by its Bluetooth name, so during pairing the phone is called
     * "AUN Remote" and its own name is kept to put back. Returns true if the name was changed
     * (the new name takes about a second to apply).
     */
    boolean renameForSetup(BluetoothAdapter adapter) {
        if (adapter == null || !canUseBluetooth()) return false;
        String current = adapter.getName();
        if (SETUP_NAME.equals(current)) return false;
        prefs().edit().putString(PREF_ORIGINAL_NAME, current).apply();
        if (adapter.setName(SETUP_NAME)) {
            onLog("Phone's Bluetooth name set to \"" + SETUP_NAME + "\" while pairing.");
            return true;
        }
        prefs().edit().remove(PREF_ORIGINAL_NAME).apply();
        return false;
    }

    /** Puts the phone's own Bluetooth name back, unless pairing is still going on. */
    void restoreName() {
        if (isSetup() || !canUseBluetooth()) return;
        String original = prefs().getString(PREF_ORIGINAL_NAME, null);
        BluetoothAdapter adapter = adapter();
        if (original == null || adapter == null || !adapter.isEnabled()) return;
        if (SETUP_NAME.equals(adapter.getName()) && adapter.setName(original)) {
            onLog("Phone's Bluetooth name put back to \"" + original + "\".");
        }
        prefs().edit().remove(PREF_ORIGINAL_NAME).apply();
    }

    private SharedPreferences prefs() { return Projector.prefs(app); }

    // ------------------------------------------------------------------ timers

    private void setupTimedOut() {
        if (!isSetup()) return;
        onLog("Pairing timed out after 3 minutes.");
        setupModel = null;
        endClassicTrial();
        stopLinks();
        KeepAliveService.stop(app);
        restoreName();
        onStatus("Pairing timed out. Try again.", false);
        if (ui != null) ui.onSetupEnded();
    }

    /** Not connected for 10 minutes straight: the projector is off or away. Stop and save battery. */
    private void giveUp() {
        giveUpScheduled = false;
        if (!isRunning() || isConnected() || isSetup()) return;
        onLog("No projector for 10 minutes; stopped to save battery.");
        stopAll();
        onStatus("Stopped: the projector wasn't found for 10 minutes", false);
    }

    private void updateGiveUpTimer() {
        boolean waiting = isRunning() && !ready && !isSetup();
        if (waiting && !giveUpScheduled) {
            giveUpScheduled = true;
            main.postDelayed(giveUp, GIVE_UP_MS);
        } else if (!waiting && giveUpScheduled) {
            giveUpScheduled = false;
            main.removeCallbacks(giveUp);
        }
    }

    // ------------------------------------------------------------------ Bluetooth off / on

    private final BroadcastReceiver bluetoothState = new BroadcastReceiver() {
        @Override public void onReceive(Context c, Intent i) {
            int state = i.getIntExtra(BluetoothAdapter.EXTRA_STATE, BluetoothAdapter.ERROR);
            if (state == BluetoothAdapter.STATE_TURNING_OFF || state == BluetoothAdapter.STATE_OFF) {
                if (!isRunning()) return;
                boolean wasSetup = isSetup();
                // The links are dead the moment Bluetooth goes off, whatever they last reported.
                if (!wasSetup && current != null) resumeAfterBluetooth = current;
                setupModel = null;
                endClassicTrial();
                cancelSetupTimer();
                stopLinks();
                onLog("Bluetooth was turned off.");
                if (resumeAfterBluetooth != null) {
                    onStatus("Bluetooth is off. It will reconnect when Bluetooth is back on.", false);
                    KeepAliveService.update(app, "Bluetooth is off");
                } else {
                    KeepAliveService.stop(app);
                    onStatus("Bluetooth is off", false);
                    if (wasSetup && ui != null) ui.onSetupEnded();
                }
            } else if (state == BluetoothAdapter.STATE_ON) {
                restoreName(); // in case pairing was cut off by Bluetooth going off
                Projector p = resumeAfterBluetooth;
                resumeAfterBluetooth = null;
                if (p != null && canUseBluetooth()) {
                    onLog("Bluetooth is back on; reconnecting to " + p.title() + ".");
                    connect(adapter(), p);
                }
            }
        }
    };

    // ------------------------------------------------------------------ keys

    /** Presses or releases a saved key ("k:3A" keyboard, "c:0030" consumer). */
    void press(String spec, boolean down) {
        if (spec == null) return;
        if (Hid.isConsumer(spec)) {
            if (down) active.consumerDown(Hid.usage(spec)); else active.consumerUp();
        } else {
            if (down) active.keyDown(Hid.usage(spec), 0); else active.keyUp();
        }
    }

    void tap(String spec) {
        press(spec, true);
        press(spec, false);
    }

    // ------------------------------------------------------------------ link callbacks

    // ------------------------------------------------------------------ setup: paired the wrong way

    /**
     * The projector paired with the phone the "classic" way (as with a phone) and never used the
     * remote over Bluetooth LE. That pairing still allows the classic keyboard link (what A005 /
     * A004 Pro use), so try that before giving up.
     */
    private boolean classicTrial;
    private BluetoothDevice trialDevice;
    /** Set when setup failed this way, for the instructions on the pairing page. */
    private BluetoothDevice wrongWayDevice;
    private final Runnable trialTimeout = () -> classicTrialFailed("the keyboard link did not connect");

    @Override public void onPairedButUnused(BluetoothDevice device) {
        if (setupModel == null || classicTrial) return;
        main.post(() -> {
            if (setupModel == null || classicTrial) return;
            onLog("Trying the classic keyboard link with " + nameOf(device) + " instead…");
            classicTrial = true; // before stopping BLE, so the setup counts as still going
            trialDevice = device;
            try { ble.stop(); } catch (RuntimeException ignored) {}
            String err = classic.start(adapter(), device);
            if (err != null) {
                classicTrialFailed(err);
                return;
            }
            active = classic;
            onStatus("The projector paired the classic way. Connecting as a keyboard…", false);
            main.removeCallbacks(trialTimeout);
            main.postDelayed(trialTimeout, 25_000);
        });
    }

    private void classicTrialSucceeded() {
        BluetoothDevice d = trialDevice;
        String model = setupModel;
        endClassicTrial();
        Projector p = new Projector(d.getAddress(), nameOf(d), model, Projector.CLASSIC, hostKey);
        Projector.save(app, p); // replaces any entry with the same address (or the same host id)
        current = p;
        setupModel = null;
        candidate = null;
        cancelSetupTimer();
        restoreName();
        onLog("Saved " + p.title() + " (" + p.address + ") with the classic keyboard link.");
        if (ui != null) ui.onProjectorAdded(p);
    }

    private void classicTrialFailed(String why) {
        if (!classicTrial) return;
        BluetoothDevice d = trialDevice;
        onLog("Classic keyboard link failed: " + why + ".");
        endClassicTrial();
        stopLinks();
        setupModel = null;
        cancelSetupTimer();
        KeepAliveService.stop(app);
        restoreName();
        wrongWayDevice = d;
        onStatus("The projector paired with the phone as a phone, not as a remote.", false);
        if (ui != null) ui.onSetupEnded();
    }

    private void endClassicTrial() {
        classicTrial = false;
        trialDevice = null;
        main.removeCallbacks(trialTimeout);
    }

    @Override public void onStatus(String s, boolean r) {
        status = s;
        ready = r;
        if (ui != null) ui.onRemoteStatus(s, r);
        if (active.isRunning()) {
            KeepAliveService.update(app, (current != null ? current.title() + " · " : "") + Texts.status(s));
        }
        updateGiveUpTimer();
        if (classicTrial && r && active == classic) classicTrialSucceeded();
    }

    @Override public void onLog(String line) {
        lines.addLast(time.format(new Date()) + "  " + line);
        while (lines.size() > 150) lines.removeFirst();
        if (ui != null) ui.onRemoteLog(logText());
    }

    @Override public void onPaired(BluetoothDevice device) {
        if (setupModel == null) return;
        String n = nameOf(device);
        String address = device.getAddress();
        // The link may show a private (changing) address while the pairing is stored under the
        // projector's fixed one. Save the fixed one, or the projector is never recognised again.
        BluetoothAdapter adapter = adapter();
        if (adapter != null && bonded(adapter, address) == null && n != null) {
            for (BluetoothDevice d : adapter.getBondedDevices()) {
                if (n.equals(nameOf(d))) {
                    onLog("Pairing is stored under " + d.getAddress() + " (link showed " + address + ").");
                    address = d.getAddress();
                    break;
                }
            }
        }
        // Earlier entries of this model whose pairing is gone are replaced, not kept as dead copies.
        // (Hosted: Projector.save replaces this projector's own old entry; others are not ours.)
        for (Projector old : hostKey != null ? new java.util.ArrayList<Projector>() : Projector.all(app)) {
            if (old.mode == Projector.BLE && old.model.equals(setupModel)
                    && !old.address.equalsIgnoreCase(address) && !pairedOnPhone(adapter, old)) {
                Projector.forget(app, old);
                onLog("Removed the old " + old.title() + " entry (no longer paired).");
            }
        }
        Projector p = new Projector(address, n, setupModel, Projector.BLE, hostKey);
        Projector.save(app, p);
        current = p;
        setupModel = null;
        candidate = null;
        cancelSetupTimer();
        ble.lockTo(this::isSavedProjector);
        restoreName();
        onLog("Saved " + p.title() + " (" + p.address + ").");
        onStatus("Connected", true);
        if (ui != null) ui.onProjectorAdded(p);
    }

    /** A saved projector reconnected: if it isn't the one shown, switch to it. */
    @Override public void onHost(BluetoothDevice device) {
        Projector m = savedFor(device);
        if (m == null) return;
        if (!m.address.equalsIgnoreCase(device.getAddress())) {
            // Recognised by name: keep its current fixed address from now on.
            Projector.forget(app, m);
            m = new Projector(device.getAddress(), m.name, m.model, Projector.BLE, m.key);
            Projector.save(app, m);
        }
        if (current == null || !current.address.equalsIgnoreCase(m.address)) {
            onLog((current == null ? "" : current.title() + " is not here; ") + m.title() + " connected, using it.");
            current = m;
            Projector.setCurrent(app, m);
        }
    }

    // ------------------------------------------------------------------ setup: already-paired projector

    /** Setup: an already-paired device that may be the projector (it can't pair a second time). */
    private BluetoothDevice candidate;

    @Override public void onCandidate(BluetoothDevice device) {
        if (!isSetup()) return;
        candidate = device;
        String n = nameOf(device);
        if (ui != null) ui.onSetupCandidate(n == null ? device.getAddress() : n);
    }

    /** The name of the candidate to ask about, or null. */
    String candidateName() {
        if (candidate == null || !isSetup()) return null;
        String n = nameOf(candidate);
        return n == null ? candidate.getAddress() : n;
    }

    /** The person said the candidate is their projector. */
    void adoptCandidate() {
        if (candidate != null && isSetup()) ble.adopt(candidate);
    }

    // ------------------------------------------------------------------ which device is which projector

    /**
     * The saved BLE projector this device is: the same address or, when the phone still has it
     * paired, the same Bluetooth name (its address seen by the phone can change).
     */
    Projector savedFor(BluetoothDevice d) {
        // Hosted: only the projector AUN Care opened the remote for. Another projector the phone
        // is paired with (the customer's second one, a neighbour's) never receives a key from it.
        java.util.List<Projector> all = new java.util.ArrayList<>();
        if (hostKey != null) {
            Projector own = Projector.byKey(app, hostKey);
            if (own != null) all.add(own);
        } else {
            all = Projector.all(app);
        }
        for (Projector p : all) {
            if (p.mode == Projector.BLE && p.address.equalsIgnoreCase(d.getAddress())) return p;
        }
        String n = nameOf(d);
        if (n == null || d.getBondState() != BluetoothDevice.BOND_BONDED) return null;
        for (Projector p : all) {
            if (p.mode == Projector.BLE && n.equals(p.name)) return p;
        }
        return null;
    }

    boolean isSavedProjector(BluetoothDevice d) { return savedFor(d) != null; }

    /** Whether the phone still has this projector paired (same address, or same name). */
    boolean pairedOnPhone(BluetoothAdapter adapter, Projector p) {
        if (adapter == null || !canUseBluetooth()) return true; // can't tell: don't block
        if (bonded(adapter, p.address) != null) return true;
        for (BluetoothDevice d : adapter.getBondedDevices()) {
            if (p.name != null && p.name.equals(nameOf(d))) return true;
        }
        return false;
    }

    boolean pairedOnPhone(Projector p) { return pairedOnPhone(adapter(), p); }

    private static String nameOf(BluetoothDevice d) {
        try {
            String n = d.getName();
            return n == null || n.isEmpty() ? null : n;
        } catch (SecurityException e) {
            return null;
        }
    }

    private static BluetoothDevice bonded(BluetoothAdapter adapter, String address) {
        if (adapter == null) return null;
        for (BluetoothDevice d : adapter.getBondedDevices()) {
            if (d.getAddress().equalsIgnoreCase(address)) return d;
        }
        return null;
    }

    String logText() {
        StringBuilder b = new StringBuilder();
        for (String l : lines) b.append(l).append('\n');
        return b.toString().trim();
    }
}
