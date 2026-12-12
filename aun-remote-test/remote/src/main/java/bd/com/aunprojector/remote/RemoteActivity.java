package bd.com.aunprojector.remote;

import android.Manifest;
import android.animation.ObjectAnimator;
import android.annotation.SuppressLint;
import android.app.Activity;
import android.app.AlertDialog;
import android.bluetooth.BluetoothAdapter;
import android.bluetooth.BluetoothDevice;
import android.bluetooth.BluetoothManager;
import android.content.ClipData;
import android.content.ClipboardManager;
import android.content.Context;
import android.content.Intent;
import android.content.SharedPreferences;
import android.content.pm.PackageManager;
import android.content.res.ColorStateList;
import android.graphics.Insets;
import android.graphics.Typeface;
import android.os.Build;
import android.os.Bundle;
import android.os.Handler;
import android.os.Looper;
import android.provider.Settings;
import android.text.Editable;
import android.text.TextWatcher;
import android.view.Gravity;
import android.view.HapticFeedbackConstants;
import android.view.KeyEvent;
import android.view.MotionEvent;
import android.view.View;
import android.view.ViewGroup;
import android.view.WindowInsets;
import android.view.WindowManager;
import android.view.inputmethod.EditorInfo;
import android.view.inputmethod.InputMethodManager;
import android.widget.EditText;
import android.widget.FrameLayout;
import android.widget.LinearLayout;
import android.widget.ScrollView;
import android.widget.TextView;
import android.widget.Toast;

import java.util.ArrayList;
import java.util.Arrays;
import java.util.List;
import java.util.Locale;

@SuppressLint("MissingPermission") // every Bluetooth call is behind withBluetooth()
@android.annotation.TargetApi(26)
public class RemoteActivity extends Activity implements Remote.Ui {

    /**
     * Whether this phone can be a remote: Android 8+ with Bluetooth LE. The host app (AUN Care)
     * shows its "Remote" entry only when this is true.
     */
    public static boolean isSupported(Context c) {
        return Build.VERSION.SDK_INT >= 26
                && c.getPackageManager().hasSystemFeature(PackageManager.FEATURE_BLUETOOTH_LE);
    }

    /** Model name to open for, one of {@link #MODELS} ("A32 Pro", ...). */
    public static final String EXTRA_MODEL = "bd.com.aunprojector.remote.MODEL";

    /** The models the remote knows, spelled the way {@link #open(Context, String)} expects. */
    public static final String[] MODELS = Projector.MODELS.clone();

    /** Opens the remote from the host app, on the projector used last (or setup if none). */
    public static void open(Context c) {
        open(c, null);
    }

    /**
     * AUN Care: opens the remote for ONE of the customer's projectors (see {@link Host}).
     *
     * @param key       the projector's id in the app (its serial); its pairing is kept under it
     * @param title     what the customer calls it, e.g. "A32 Pro"
     * @param label     a short second line to tell two of one model apart, e.g. "…3329" (or null)
     * @param mode      how it pairs: "ble" (its Bluetooth menu finds the phone), "classic" (its
     *                  Bluetooth Speaker app), "google_tv" (Google's own remote instead)
     * @param menu      extra keys from the website ("k:XX" / "c:XXXX"), null when it has none
     * @param lang      "bn" or "en": AUN Care's language
     * @return false when the details can't be used (nothing opens)
     */
    public static boolean openFor(Context c, String key, String title, String label, String mode,
                                  String menu, String input, String focusIn, String focusOut, String lang) {
        Intent i = new Intent(c, RemoteActivity.class)
                .putExtra(Host.EXTRA_KEY, key).putExtra(Host.EXTRA_TITLE, title).putExtra(Host.EXTRA_LABEL, label)
                .putExtra(Host.EXTRA_MODE, mode).putExtra(Host.EXTRA_MENU, menu).putExtra(Host.EXTRA_INPUT, input)
                .putExtra(Host.EXTRA_FOCUS_IN, focusIn).putExtra(Host.EXTRA_FOCUS_OUT, focusOut)
                .putExtra(Host.EXTRA_LANG, lang);
        if (Host.from(i) == null) return false;
        if (!(c instanceof Activity)) i.addFlags(Intent.FLAG_ACTIVITY_NEW_TASK);
        c.startActivity(i);
        return true;
    }

    /**
     * AUN Care, after every device-list load: the projectors (serials) that are still the
     * customer's. Pairings saved for any other projector are forgotten, the notification stops
     * pointing at one, and a connection to one is stopped. So a projector that left the account
     * (transferred, removed, its remote turned off on the website, another person logged in)
     * can't be reached from this phone any more. An empty list (logged out) forgets them all.
     */
    public static void keepOnly(Context c, java.util.Collection<String> keys) {
        java.util.Set<String> keep = new java.util.HashSet<>();
        if (keys != null) for (String k : keys) if (k != null && !k.trim().isEmpty()) keep.add(k.trim());
        for (Projector p : Projector.all(c)) {
            if (!p.key.isEmpty() && !keep.contains(p.key)) Projector.forget(c, p);
        }
        Host last = Host.last(c);
        if (last != null && !keep.contains(last.key)) Host.forgetLast(c);
        Remote r = Remote.peek();
        if (r != null && r.hostKey() != null && !keep.contains(r.hostKey())) {
            r.stopAll();
            r.current = null;
            r.setHost(null);
        }
    }

    /**
     * Opens the remote for one model, e.g. from that projector's card in AUN Care: connects to the
     * saved projector of that model, or goes straight to its pairing steps if it isn't paired yet.
     * An unknown model name behaves like {@link #open(Context)}.
     */
    public static void open(Context c, String model) {
        Intent i = new Intent(c, RemoteActivity.class);
        if (model != null) i.putExtra(EXTRA_MODEL, model);
        if (!(c instanceof Activity)) i.addFlags(Intent.FLAG_ACTIVITY_NEW_TASK);
        c.startActivity(i);
    }

    private static final String PREF_TOUCHPAD = "touchpad_mode";
    private static final String PREF_TP_LESSON_SEEN = "touchpad_lesson_seen";
    private static final int REQ_PERMS = 1, REQ_ENABLE_BT = 2;

    // Pages of the bottom sheet
    private static final int PAGE_NONE = 0, PAGE_MENU = 1, PAGE_MODEL = 2, PAGE_METHOD = 3,
            PAGE_BLE = 4, PAGE_CLASSIC = 5, PAGE_LOG = 7, PAGE_SWITCH = 8, PAGE_GOOGLE_TV = 9;

    private final Handler main = new Handler(Looper.getMainLooper());
    private Remote remote;
    /** Opened by AUN Care for one projector, else null (standalone). */
    private Host host;
    private ModelKeys keys = ModelKeys.NONE; // extra keys of the current projector's model
    private BluetoothAdapter adapter;
    private SharedPreferences prefs;
    private float dp;

    private View content, device, statusDot, controls, typingBar, scrim, pad;
    private LinearLayout sheet, sheetBody;
    private ScrollView sheetScroll;
    private TextView deviceName, status;
    private DpadView dpad;
    private EditText typeField;

    private int page = PAGE_NONE;
    private String setupModel;        // model being added
    private boolean setupFailed;      // pairing timed out / couldn't start: offer "Try again"
    private boolean ready;                     // last status from the link
    private boolean shownReady, shownRunning; // what the open sheet was drawn for
    private TextView liveStatus;      // status line inside the open sheet
    private TextView logView;         // log inside the open sheet
    private Runnable pendingBt;       // what to do once Bluetooth permission / power is sorted
    private long lastHint;
    private String typed = "";        // what we've typed on the projector since the keyboard opened
    private boolean ignoreText;

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        Texts.init(this, getIntent() == null ? null : getIntent().getStringExtra(Host.EXTRA_LANG));
        if (!isSupported(this)) {
            Toast.makeText(this, Texts.t("The remote needs Android 8 or newer with Bluetooth."), Toast.LENGTH_LONG).show();
            finish();
            return;
        }
        host = Host.from(getIntent());
        // Reopened without a projector (from its notification, or by Android after the app was
        // closed): inside AUN Care that is the last projector, never the standalone model list.
        if (host == null && Host.isHostedApp(this)) host = Host.last(this);
        if (host == null && Host.isHostedApp(this)) { finish(); return; }
        setContentView(R.layout.remote_activity);
        getWindow().addFlags(WindowManager.LayoutParams.FLAG_KEEP_SCREEN_ON);
        dp = getResources().getDisplayMetrics().density;

        prefs = Projector.prefs(this);
        BluetoothManager bm = (BluetoothManager) getSystemService(Context.BLUETOOTH_SERVICE);
        adapter = bm == null ? null : bm.getAdapter();
        remote = Remote.get(this);
        if (host != null) host.remember(this);
        remote.setHost(host == null ? null : host.key);

        content = findViewById(R.id.content);
        device = findViewById(R.id.device);
        deviceName = findViewById(R.id.deviceName);
        status = findViewById(R.id.status);
        statusDot = findViewById(R.id.statusDot);
        controls = findViewById(R.id.controls);
        typingBar = findViewById(R.id.typingBar);
        typeField = findViewById(R.id.typeField);
        scrim = findViewById(R.id.scrim);
        sheet = findViewById(R.id.sheet);
        sheetBody = findViewById(R.id.sheetBody);
        sheetScroll = findViewById(R.id.sheetScroll);
        pad = findViewById(R.id.pad);
        dpad = findViewById(R.id.dpad);

        applyInsets();

        final boolean[] dpadSent = {false};
        dpad.setListener(new DpadView.Listener() {
            @Override public void onDown(int zone) {
                dpadSent[0] = ensureConnected();
                if (!dpadSent[0]) return;
                int usage = zone == DpadView.UP ? Hid.KEY_UP : zone == DpadView.DOWN ? Hid.KEY_DOWN
                        : zone == DpadView.LEFT ? Hid.KEY_LEFT : zone == DpadView.RIGHT ? Hid.KEY_RIGHT : Hid.KEY_ENTER;
                remote.active.keyDown(usage, 0);
            }
            @Override public void onUp(int zone) {
                if (dpadSent[0]) remote.active.keyUp();
                dpadSent[0] = false;
            }
        });
        bindConsumer(R.id.back, Hid.CC_BACK);
        bindConsumer(R.id.home, Hid.CC_HOME);
        bindConsumer(R.id.volUp, Hid.CC_VOL_UP);
        bindConsumer(R.id.volDown, Hid.CC_VOL_DOWN);
        bindConsumer(R.id.mute, Hid.CC_MUTE);
        // Model-specific extras (input, menu, focus): only for models traced in ModelKeys.
        bindSpec(R.id.menuKey, () -> keys.menu);
        bindSpec(R.id.input, () -> keys.input);
        bindFocus(R.id.focusIn, () -> keys.focusIn);
        bindFocus(R.id.focusOut, () -> keys.focusOut);
        bindTouchpad(pad);
        findViewById(R.id.modeToggle).setOnClickListener(v -> {
            boolean on = !prefs.getBoolean(PREF_TOUCHPAD, false);
            setTouchpad(on);
            if (on && !prefs.getBoolean(PREF_TP_LESSON_SEEN, false)) showTouchpadLesson();
        });
        setTouchpad(prefs.getBoolean(PREF_TOUCHPAD, false));

        findViewById(R.id.keyboard).setOnClickListener(v -> openTyping());
        findViewById(R.id.typeDone).setOnClickListener(v -> closeTyping());
        findViewById(R.id.power).setOnClickListener(v -> confirmPower());
        View close = findViewById(R.id.close);
        close.setVisibility(host != null ? View.VISIBLE : View.GONE);
        close.setOnClickListener(v -> finish());
        device.setOnClickListener(v -> openSheet(PAGE_MENU));
        scrim.setOnClickListener(v -> closeSheet());
        setupTyping();
        localize();
        Fonts.applyAll(findViewById(R.id.root));

        if (!remote.hasLog()) remote.onLog("AUN Remote " + Remote.VERSION + " in " + getPackageName() + " " + versionName());
        refreshDevice();
        main.post(this::startup);
    }

    /** The layout's own words and spoken labels, in the app's language. */
    private void localize() {
        ((TextView) findViewById(R.id.status)).setText(statusLine(Texts.t("Not connected")));
        ((TextView) findViewById(R.id.focusLabel)).setText(Texts.t("Focus"));
        ((TextView) findViewById(R.id.padHint)).setText(Texts.t(
                "Slide to move · tap to click · two fingers to scroll\nDouble-tap and hold, then slide, to drag (seek bars)"));
        typeField.setHint(Texts.t("Type — it appears on the projector"));
        describe(R.id.close, "Back");
        describe(R.id.power, "Turn off the projector");
        describe(R.id.input, "Input source");
        describe(R.id.menuKey, "Menu");
        describe(R.id.focusOut, "Focus minus");
        describe(R.id.focusIn, "Focus plus");
        describe(R.id.back, "Back");
        describe(R.id.home, "Home");
        describe(R.id.keyboard, "Type on the projector");
        describe(R.id.mute, "Mute");
        describe(R.id.volDown, "Volume down");
        describe(R.id.volUp, "Volume up");
        describe(R.id.typeDone, "Close keyboard");
        describe(R.id.pad, "Touchpad");
    }

    private void describe(int id, String en) { findViewById(id).setContentDescription(Texts.t(en)); }

    /** The projector this screen is for: hosted = the one AUN Care opened it for (saved or not). */
    private Projector saved() {
        return host != null ? Projector.byKey(this, host.key) : Projector.current(this);
    }

    /** First open: set up a projector. Afterwards: reconnect to the one used last. */
    private void startup() {
        if (host != null) { startupHosted(); return; }
        String want = getIntent() == null ? null : getIntent().getStringExtra(EXTRA_MODEL);
        if (want != null) getIntent().removeExtra(EXTRA_MODEL); // act on it once, not on rotation
        if (want != null && !Arrays.asList(Projector.MODELS).contains(want)) want = null;
        if (remote.isRunning() && (want == null || isCurrentModel(want))) return;
        final String model = want;
        withBluetooth(() -> {
            restoreNameIfNeeded();
            if (model != null) {
                // Opened from a projector in AUN Care: use that one, or pair it if it's new here.
                Projector saved = savedOfModel(model);
                if (saved == null) setUpModel(model);
                else if (!isCurrentModel(model) || !remote.isRunning()) connect(saved);
                return;
            }
            if (remote.isRunning()) return;
            Projector p = Projector.current(this);
            if (p == null) openSheet(PAGE_MODEL);
            else connect(p);
        });
    }

    /**
     * AUN Care: this projector only. Already connected to it: nothing to do. Paired before: connect
     * (switching away from another of the customer's projectors). New: its own pairing steps.
     */
    private void startupHosted() {
        if (host.isGoogleTv()) {
            setupModel = host.title;
            showPage(PAGE_GOOGLE_TV);
            return;
        }
        Projector own = Projector.byKey(this, host.key);
        if (own != null && remote.isRunning() && remote.current != null && host.key.equals(remote.current.key)) return;
        withBluetooth(() -> {
            restoreNameIfNeeded();
            Projector p = Projector.byKey(this, host.key);
            if (p == null) setUpHosted();
            else connect(p);
        });
    }

    /** Pairs the hosted projector the way its model pairs (the website says which). */
    private void setUpHosted() {
        if (host.linkMode() == Projector.BLE) startBleSetup(host.title);
        else { setupModel = host.title; showPage(PAGE_CLASSIC); }
    }

    @Override
    protected void onNewIntent(Intent intent) {
        super.onNewIntent(intent);
        setIntent(intent);
        Host h = Host.from(intent);
        if (h != null) {
            // Another of the customer's projectors (or the same one again) from AUN Care.
            Texts.init(this, intent.getStringExtra(Host.EXTRA_LANG));
            boolean other = host == null || !host.key.equals(h.key);
            host = h;
            host.remember(this);
            remote.setHost(host.key);
            if (other && page != PAGE_NONE) closeSheet();
            refreshDevice();
            startup();
            return;
        }
        if (intent.hasExtra(EXTRA_MODEL)) startup();
    }

    private boolean isCurrentModel(String model) {
        return remote.current != null && model.equals(remote.current.model);
    }

    /** The saved projector of this model: the one in use if it matches, else the first saved. */
    private Projector savedOfModel(String model) {
        if (isCurrentModel(model)) return remote.current;
        for (Projector p : Projector.all(this)) if (model.equals(p.model)) return p;
        return null;
    }

    /** Starts pairing a projector of this model the way that model pairs. */
    private void setUpModel(String m) {
        if (Projector.isCertified(m)) {
            setupModel = m;
            showPage(PAGE_GOOGLE_TV);
        } else if (Projector.modeFor(m) == Projector.BLE) {
            startBleSetup(m);
        } else {
            setupModel = m;
            showPage(PAGE_CLASSIC);
        }
    }

    @Override
    protected void onStart() {
        super.onStart();
        remote.attach(this);
    }

    @Override
    protected void onResume() {
        super.onResume();
        // Coming back from the phone's Bluetooth settings: show the newly paired projector.
        if (page == PAGE_CLASSIC) renderSheet();
    }

    @Override
    protected void onStop() {
        remote.detach(this);
        super.onStop();
    }

    @Override
    protected void onDestroy() {
        stopWatchingPairing();
        super.onDestroy();
    }

    @Override
    @SuppressWarnings("deprecation")
    public void onBackPressed() {
        if (page != PAGE_NONE) closeSheet();
        else if (typingBar.getVisibility() == View.VISIBLE) closeTyping();
        else super.onBackPressed();
    }

    /** While the app is open and connected, the phone's own volume buttons drive the projector. */
    @Override
    public boolean dispatchKeyEvent(KeyEvent e) {
        int code = e.getKeyCode();
        if ((code == KeyEvent.KEYCODE_VOLUME_UP || code == KeyEvent.KEYCODE_VOLUME_DOWN)
                && remote.isConnected()) {
            int usage = code == KeyEvent.KEYCODE_VOLUME_UP ? Hid.CC_VOL_UP : Hid.CC_VOL_DOWN;
            if (e.getAction() == KeyEvent.ACTION_DOWN && e.getRepeatCount() == 0) {
                remote.active.consumerDown(usage);
            } else if (e.getAction() == KeyEvent.ACTION_UP) {
                remote.active.consumerUp();
            }
            return true; // don't change the phone's own volume
        }
        return super.dispatchKeyEvent(e);
    }

    /** Draw behind the system bars and the keyboard, and pad the content ourselves. */
    private void applyInsets() {
        if (Build.VERSION.SDK_INT < 30) return; // older phones resize the window for us
        getWindow().setDecorFitsSystemWindows(false);
        final int sheetTop = (int) (56 * dp);
        findViewById(R.id.root).setOnApplyWindowInsetsListener((v, in) -> {
            Insets sys = in.getInsets(WindowInsets.Type.systemBars() | WindowInsets.Type.displayCutout());
            Insets ime = in.getInsets(WindowInsets.Type.ime());
            content.setPadding(sys.left, sys.top, sys.right, Math.max(sys.bottom, ime.bottom));
            sheet.setPadding(sys.left, (int) (12 * dp), sys.right, sys.bottom);
            ((FrameLayout.LayoutParams) sheet.getLayoutParams()).topMargin = sys.top + sheetTop;
            return in;
        });
    }

    /** The small line under the title: "…3329 · Connected" when AUN Care named the unit. */
    private String statusLine(String shown) {
        return host != null && host.label != null && !host.label.isEmpty() ? host.label + " · " + shown : shown;
    }

    // ------------------------------------------------------------------ Remote.Ui

    @Override
    public void onRemoteStatus(String s, boolean ready) {
        this.ready = ready;
        String shown = shownStatus(s);
        status.setText(statusLine(shown));
        int dot = ready ? R.color.remote_ok : remote.isRunning() ? R.color.remote_wait : R.color.remote_off;
        statusDot.setBackgroundTintList(ColorStateList.valueOf(getColor(dot)));
        if (liveStatus != null) liveStatus.setText(shown);
        refreshDevice();
        if (page == PAGE_MENU && (ready != shownReady || remote.isRunning() != shownRunning)) keepScroll();
    }

    private String shownStatus(String s) {
        if (remote.isRunning()) return Texts.status(s);
        if ("Stopped".equals(s)) {
            if (saved() == null) {
                return Texts.t(host != null ? "Tap here to pair your projector" : "Tap here to add your projector");
            }
            return Texts.t("Not connected · tap to connect");
        }
        return Texts.status(s);
    }

    @Override
    public void onRemoteLog(String all) {
        if (logView != null) logView.setText(all);
    }

    @Override
    public void onSetupCandidate(String name) {
        if (page == PAGE_BLE) keepScroll();
    }

    @Override
    public void onSetupEnded() {
        setupFailed = true;
        if (page == PAGE_BLE) renderSheet();
    }

    @Override
    public void onProjectorAdded(Projector p) {
        restoreNameIfNeeded();
        if (page == PAGE_BLE) closeSheet();
        refreshDevice();
        Toast.makeText(this, Texts.f("%s is paired. Your remote is ready.", p.title()), Toast.LENGTH_LONG).show();
    }

    // ------------------------------------------------------------------ certified (Google TV) models

    private static final String GOOGLE_HOME = "com.google.android.apps.chromecast.app";
    private static final String GOOGLE_TV = "com.google.android.videos";

    /** Opens the app, or its Play Store page if it isn't installed. */
    private void openApp(String pkg) {
        Intent i = getPackageManager().getLaunchIntentForPackage(pkg);
        if (i == null) i = new Intent(Intent.ACTION_VIEW, android.net.Uri.parse("market://details?id=" + pkg));
        try {
            startActivity(i);
        } catch (android.content.ActivityNotFoundException e) {
            startActivity(new Intent(Intent.ACTION_VIEW,
                    android.net.Uri.parse("https://play.google.com/store/apps/details?id=" + pkg)));
        }
    }

    private void refreshDevice() {
        if (host != null) {
            // Always the projector AUN Care opened it for. The end of its serial goes on the
            // line below (statusLine): on one line with the model it did not fit next to the
            // mouse + power buttons and showed as "AUN A004 Pro · …9…" (owner, 2026-12-11).
            deviceName.setText(host.title);
            keys = host.keys;
            showExtras();
            return;
        }
        Projector p = remote.current != null ? remote.current : Projector.current(this);
        if (remote.isSetup()) deviceName.setText(Texts.t("New projector"));
        else deviceName.setText(p == null ? Texts.t("AUN Remote") : p.title());
        refreshExtras(p);
    }

    /** Shows the input / menu / focus buttons only if this model's remote keys are known. */
    private void refreshExtras(Projector p) {
        keys = p == null || remote.isSetup() ? ModelKeys.NONE : ModelKeys.forProjector(p.model, p.name);
        showExtras();
    }

    private void showExtras() {
        findViewById(R.id.extras).setVisibility(keys.any() ? View.VISIBLE : View.GONE);
        findViewById(R.id.input).setVisibility(keys.input != null ? View.VISIBLE : View.GONE);
        findViewById(R.id.menuKey).setVisibility(keys.menu != null ? View.VISIBLE : View.GONE);
        findViewById(R.id.focusPill).setVisibility(keys.hasFocus() ? View.VISIBLE : View.INVISIBLE);
    }

    // ------------------------------------------------------------------ connecting

    private void connect(Projector p) {
        withBluetooth(() -> {
            restoreNameIfNeeded();
            remote.connect(adapter, p);
            refreshDevice();
        });
    }

    /** A32 Pro / U002 Pro: the phone shows up in the projector's own Bluetooth menu. */
    private void startBleSetup(String model) {
        withBluetooth(() -> {
            remote.stopAll();
            setupModel = model;
            setupFailed = false;
            showPage(PAGE_BLE);
            // The projector lists the phone by its Bluetooth name; Remote calls it "AUN Remote"
            // while pairing so it's easy to pick, and puts the real name back right after
            // (also on timeout, cancel, or Bluetooth going off).
            if (remote.renameForSetup(adapter)) {
                main.postDelayed(() -> { if (page == PAGE_BLE) beginBleSetup(model); }, 1200);
            } else {
                beginBleSetup(model);
            }
        });
    }

    private void beginBleSetup(String model) {
        setupFailed = remote.startBleSetup(model) != null;
        if (page == PAGE_BLE) renderSheet();
    }

    /** Leaving the pairing page without a new projector: stop advertising, go back to the saved one. */
    private void cancelBleSetup() {
        remote.stopAll(); // also puts the phone's name back
        Projector p = saved();
        if (p != null) connect(p);
    }

    private void restoreNameIfNeeded() {
        remote.restoreName();
    }

    private void withBluetooth(Runnable r) {
        if (adapter == null) {
            Toast.makeText(this, Texts.t("This phone has no Bluetooth."), Toast.LENGTH_LONG).show();
            return;
        }
        if (!hasPermissions()) {
            pendingBt = r;
            askPermissions();
            return;
        }
        if (!adapter.isEnabled()) {
            pendingBt = r;
            startActivityForResult(new Intent(BluetoothAdapter.ACTION_REQUEST_ENABLE), REQ_ENABLE_BT);
            return;
        }
        r.run();
    }

    private boolean hasPermissions() {
        if (Build.VERSION.SDK_INT < 31) return true;
        return checkSelfPermission(Manifest.permission.BLUETOOTH_ADVERTISE) == PackageManager.PERMISSION_GRANTED
                && checkSelfPermission(Manifest.permission.BLUETOOTH_CONNECT) == PackageManager.PERMISSION_GRANTED;
    }

    private void askPermissions() {
        List<String> p = new ArrayList<>();
        if (Build.VERSION.SDK_INT >= 31) {
            p.add(Manifest.permission.BLUETOOTH_ADVERTISE);
            p.add(Manifest.permission.BLUETOOTH_CONNECT);
        }
        // Optional: lets the "connected" notification show. The connection works without it.
        if (Build.VERSION.SDK_INT >= 33) p.add(Manifest.permission.POST_NOTIFICATIONS);
        requestPermissions(p.toArray(new String[0]), REQ_PERMS);
    }

    @Override
    public void onRequestPermissionsResult(int requestCode, String[] permissions, int[] results) {
        super.onRequestPermissionsResult(requestCode, permissions, results);
        if (requestCode != REQ_PERMS) return;
        Runnable r = pendingBt;
        pendingBt = null;
        if (hasPermissions()) {
            if (r != null) withBluetooth(r);
        } else {
            remote.onStatus("Allow \"Nearby devices\" for this app, then try again", false);
            // Denied for good ("Don't ask again"): only the app's settings can turn it on.
            if (Build.VERSION.SDK_INT >= 31 && !shouldShowRequestPermissionRationale(Manifest.permission.BLUETOOTH_CONNECT)) {
                new AlertDialog.Builder(this)
                        .setTitle(Texts.t("Allow Nearby devices"))
                        .setMessage(Texts.t("The remote talks to your projector over Bluetooth. Open this app's settings, choose Permissions, and allow Nearby devices."))
                        .setPositiveButton(Texts.t("Open settings"), (d, w) -> startActivity(new Intent(
                                Settings.ACTION_APPLICATION_DETAILS_SETTINGS, android.net.Uri.fromParts("package", getPackageName(), null))))
                        .setNegativeButton(Texts.t("Cancel"), null)
                        .show();
            }
        }
    }

    @Override
    protected void onActivityResult(int requestCode, int resultCode, Intent data) {
        super.onActivityResult(requestCode, resultCode, data);
        if (requestCode != REQ_ENABLE_BT) return;
        Runnable r = pendingBt;
        pendingBt = null;
        if (adapter != null && adapter.isEnabled()) {
            if (r != null) r.run();
        } else {
            remote.onStatus("Bluetooth is off", false);
        }
    }

    // ------------------------------------------------------------------ buttons

    private boolean ensureConnected() {
        if (remote.isConnected()) return true;
        // Shake the projector name: that's where connecting happens.
        ObjectAnimator.ofFloat(device, "translationX", 0, 10 * dp, -10 * dp, 6 * dp, -6 * dp, 0)
                .setDuration(380).start();
        long now = System.currentTimeMillis();
        if (now - lastHint > 3000) {
            lastHint = now;
            Toast.makeText(this, Texts.t(saved() == null
                    ? (host != null ? "Pair your projector first: tap its name at the top." : "Add your projector first: tap the name at the top.")
                    : "Not connected yet. Tap the name at the top to connect."), Toast.LENGTH_SHORT).show();
        }
        return false;
    }

    /** Shortest focus press, in ms: what one press of the IR remote lasts (seen: about 200 ms). */
    private static final long FOCUS_MIN_HOLD = 220;

    /**
     * Focus keys stay down while the finger is down, so holding keeps the lens moving. A quick tap
     * is stretched to the IR remote's own press length: the 0.5.0 focus finder sent F9/F10 as
     * instant taps, which most likely moved the motor too little to see.
     */
    private void bindFocus(int id, java.util.function.Supplier<String> spec) {
        final long[] downAt = {0};
        final String[] held = {null}; // the key that is down, until its (stretched) release
        final Runnable up = () -> {
            remote.press(held[0], false);
            held[0] = null;
        };
        bindPress(findViewById(id), () -> {
            if (held[0] != null) {
                main.removeCallbacks(up); // pressed again before the stretched press ended: stay down
            } else {
                held[0] = spec.get();
                remote.press(held[0], true);
            }
            downAt[0] = System.currentTimeMillis();
        }, () -> {
            if (held[0] == null) return;
            long left = FOCUS_MIN_HOLD - (System.currentTimeMillis() - downAt[0]);
            if (left > 0) main.postDelayed(up, left); else up.run();
        });
    }

    /** A model-specific key: whatever ModelKeys says for the current projector, held while touched. */
    private void bindSpec(int id, java.util.function.Supplier<String> spec) {
        final String[] held = {null};
        bindPress(findViewById(id), () -> {
            held[0] = spec.get();
            remote.press(held[0], true);
        }, () -> {
            remote.press(held[0], false);
            held[0] = null;
        });
    }

    private void bindConsumer(int id, int usage) {
        bindPress(findViewById(id), () -> remote.active.consumerDown(usage), () -> remote.active.consumerUp());
    }

    /**
     * Key goes down when the finger touches and up when it lifts, so holding a button
     * repeats (arrows, volume) and long-presses work, exactly like a real remote.
     */
    @SuppressLint("ClickableViewAccessibility")
    private void bindPress(View v, Runnable down, Runnable up) {
        final boolean[] isDown = {false};
        v.setOnTouchListener((view, e) -> {
            switch (e.getActionMasked()) {
                case MotionEvent.ACTION_DOWN:
                    view.setPressed(true);
                    view.performHapticFeedback(HapticFeedbackConstants.VIRTUAL_KEY);
                    isDown[0] = ensureConnected();
                    if (isDown[0]) down.run();
                    break;
                case MotionEvent.ACTION_UP:
                case MotionEvent.ACTION_CANCEL:
                    view.setPressed(false);
                    if (isDown[0]) { isDown[0] = false; up.run(); }
                    break;
                default:
                    break;
            }
            return true;
        });
    }

    private void confirmPower() {
        if (!ensureConnected()) return;
        new AlertDialog.Builder(this)
                .setTitle(Texts.t("Turn off the projector?"))
                .setMessage(Texts.t("You can't turn it back on from the phone. Use the projector's own remote or power button for that."))
                .setPositiveButton(Texts.t("Turn off"), (d, w) -> {
                    remote.onLog("Power key sent.");
                    remote.active.consumerDown(Hid.CC_POWER);
                    // A short press, like the projector's own remote (a long one opens a menu).
                    main.postDelayed(() -> remote.active.consumerUp(), 120);
                })
                .setNegativeButton(Texts.t("Cancel"), null)
                .show();
    }

    private TouchpadTutorial lesson;

    /** First time on the touchpad: a short animated lesson over it (move, click, scroll, drag). */
    private void showTouchpadLesson() {
        if (lesson != null) return;
        FrameLayout stage = findViewById(R.id.stage);
        lesson = new TouchpadTutorial(this, () -> {
            prefs.edit().putBoolean(PREF_TP_LESSON_SEEN, true).apply();
            hideTouchpadLesson();
        });
        stage.addView(lesson, new FrameLayout.LayoutParams(
                ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.MATCH_PARENT));
        lesson.setAlpha(0f);
        lesson.animate().alpha(1f).setDuration(200).start();
    }

    private void hideTouchpadLesson() {
        if (lesson == null) return;
        ((ViewGroup) lesson.getParent()).removeView(lesson);
        lesson = null;
    }

    private void setTouchpad(boolean on) {
        if (!on) hideTouchpadLesson();
        dpad.setVisibility(on ? View.GONE : View.VISIBLE);
        pad.setVisibility(on ? View.VISIBLE : View.GONE);
        prefs.edit().putBoolean(PREF_TOUCHPAD, on).apply();
        // The top-bar button shows what a tap switches TO.
        android.widget.ImageButton t = findViewById(R.id.modeToggle);
        t.setImageResource(on ? R.drawable.remote_ic_dpad : R.drawable.remote_ic_mouse);
        t.setContentDescription(Texts.t(on ? "Switch to D-pad" : "Switch to touchpad"));
    }

    @SuppressLint("ClickableViewAccessibility")
    private void bindTouchpad(View pad) {
        final float speed = 1.6f / dp * 2f;      // finger pixels -> pointer counts
        final float[] last = new float[2];
        final float[] rest = new float[2];       // sub-count leftovers so slow moves still move
        final float[] scroll = new float[2];     // [lastAvgY, accumulated]
        final float[] moved = new float[1];
        final long[] downAt = new long[1];
        final boolean[] twoFinger = new boolean[1];
        final boolean[] live = new boolean[1];
        // Drag, like a laptop touchpad: tap, then touch again straight away and slide. The button
        // stays held until the finger lifts, so seek bars (Netflix, Prime Video) can be dragged.
        final long[] lastTapUp = new long[1];
        final boolean[] dragging = new boolean[1];
        final TextView hint = findViewById(R.id.padHint);
        final CharSequence idleHint = hint.getText();

        pad.setOnTouchListener((v, e) -> {
            switch (e.getActionMasked()) {
                case MotionEvent.ACTION_DOWN:
                    v.getParent().requestDisallowInterceptTouchEvent(true);
                    live[0] = ensureConnected();
                    last[0] = e.getX(); last[1] = e.getY();
                    rest[0] = rest[1] = 0;
                    moved[0] = 0;
                    downAt[0] = e.getEventTime();
                    twoFinger[0] = false;
                    dragging[0] = live[0] && e.getEventTime() - lastTapUp[0] < 300;
                    if (dragging[0]) {
                        v.performHapticFeedback(HapticFeedbackConstants.LONG_PRESS);
                        remote.active.mouseButton(true);
                        hint.setText(Texts.t("Dragging — lift your finger to let go"));
                        v.setActivated(true);
                    }
                    break;
                case MotionEvent.ACTION_POINTER_DOWN:
                    if (dragging[0]) break;  // keep dragging with one finger; no scrolling mid-drag
                    twoFinger[0] = true;
                    scroll[0] = avgY(e);
                    scroll[1] = 0;
                    break;
                case MotionEvent.ACTION_MOVE:
                    if (!live[0]) break;
                    if (twoFinger[0]) {
                        if (e.getPointerCount() >= 2) {
                            float y = avgY(e);
                            scroll[1] += y - scroll[0];
                            scroll[0] = y;
                            float step = 28 * dp;
                            while (Math.abs(scroll[1]) >= step) {
                                int dir = scroll[1] > 0 ? 1 : -1; // fingers down = wheel up (like a phone)
                                remote.active.mouseScroll(dir);
                                scroll[1] -= dir * step;
                            }
                        }
                    } else {
                        float fx = (e.getX() - last[0]) * speed + rest[0];
                        float fy = (e.getY() - last[1]) * speed + rest[1];
                        int dx = (int) fx, dy = (int) fy;
                        rest[0] = fx - dx; rest[1] = fy - dy;
                        moved[0] += Math.abs(e.getX() - last[0]) + Math.abs(e.getY() - last[1]);
                        last[0] = e.getX(); last[1] = e.getY();
                        if (dx != 0 || dy != 0) remote.active.mouseMove(dx, dy);
                    }
                    break;
                case MotionEvent.ACTION_UP:
                case MotionEvent.ACTION_CANCEL:
                    if (dragging[0]) {
                        // Releasing the drag (a quick second tap ends here too = a double-click).
                        remote.active.mouseButton(false);
                        dragging[0] = false;
                        lastTapUp[0] = 0;
                        hint.setText(idleHint);
                        v.setActivated(false);
                    } else if (e.getActionMasked() == MotionEvent.ACTION_UP && live[0] && !twoFinger[0]
                            && moved[0] < 10 * dp && e.getEventTime() - downAt[0] < 250) {
                        v.performHapticFeedback(HapticFeedbackConstants.VIRTUAL_KEY);
                        remote.active.mouseButton(true);
                        remote.active.mouseButton(false);
                        lastTapUp[0] = e.getEventTime();
                    } else {
                        lastTapUp[0] = 0;
                    }
                    break;
                default:
                    break;
            }
            return true;
        });
    }

    private static float avgY(MotionEvent e) {
        float s = 0;
        for (int i = 0; i < e.getPointerCount(); i++) s += e.getY(i);
        return s / e.getPointerCount();
    }

    // ------------------------------------------------------------------ live typing

    /**
     * The projector can't tell the phone when a text box is selected (only certified Google TV
     * does that), so typing is one tap away instead: everything typed here, including corrections
     * and voice typing from the phone's keyboard, appears on the projector as it happens.
     */
    private void setupTyping() {
        typeField.addTextChangedListener(new TextWatcher() {
            @Override public void beforeTextChanged(CharSequence s, int a, int b, int c) {}
            @Override public void onTextChanged(CharSequence s, int a, int b, int c) {}
            @Override public void afterTextChanged(Editable e) {
                if (ignoreText) return;
                syncTyped(e.toString());
            }
        });
        // Backspace on an empty box still deletes on the projector.
        typeField.setOnKeyListener((v, code, e) -> {
            if (code == KeyEvent.KEYCODE_DEL && e.getAction() == KeyEvent.ACTION_DOWN
                    && typeField.length() == 0 && remote.isConnected()) {
                tapKey(Hid.KEY_BACKSPACE);
            }
            return false;
        });
        typeField.setOnEditorActionListener((v, actionId, e) -> {
            boolean enter = actionId == EditorInfo.IME_ACTION_GO
                    || (e != null && e.getKeyCode() == KeyEvent.KEYCODE_ENTER && e.getAction() == KeyEvent.ACTION_DOWN);
            if (!enter) return false;
            if (remote.isConnected()) tapKey(Hid.KEY_ENTER);
            clearTyped();
            return true;
        });
    }

    private void syncTyped(String now) {
        if (!remote.isConnected()) { ensureConnected(); return; }
        StringBuilder ok = new StringBuilder();
        boolean dropped = false;
        for (int i = 0; i < now.length(); i++) {
            char c = now.charAt(i);
            if (Hid.forChar(c) != null && c != '\n') ok.append(c); else dropped = true;
        }
        String target = ok.toString();
        int p = 0;
        while (p < typed.length() && p < target.length() && typed.charAt(p) == target.charAt(p)) p++;
        for (int i = typed.length(); i > p; i--) tapKey(Hid.KEY_BACKSPACE);
        remote.active.typeText(target.substring(p));
        typed = target;
        if (dropped) {
            long t = System.currentTimeMillis();
            if (t - lastHint > 4000) {
                lastHint = t;
                Toast.makeText(this, Texts.t("Only English letters, numbers and symbols can be typed."), Toast.LENGTH_SHORT).show();
            }
        }
    }

    private void tapKey(int usage) {
        remote.active.keyDown(usage, 0);
        remote.active.keyUp();
    }

    private void clearTyped() {
        ignoreText = true;
        typeField.setText("");
        ignoreText = false;
        typed = "";
    }

    private void openTyping() {
        if (!ensureConnected()) return;
        clearTyped();
        controls.setVisibility(View.GONE);
        typingBar.setVisibility(View.VISIBLE);
        typeField.requestFocus();
        typeField.post(() -> imm().showSoftInput(typeField, InputMethodManager.SHOW_IMPLICIT));
    }

    private void closeTyping() {
        imm().hideSoftInputFromWindow(typeField.getWindowToken(), 0);
        typeField.clearFocus();
        typingBar.setVisibility(View.GONE);
        controls.setVisibility(View.VISIBLE);
        clearTyped();
    }

    private InputMethodManager imm() {
        return (InputMethodManager) getSystemService(INPUT_METHOD_SERVICE);
    }

    // ------------------------------------------------------------------ bottom sheet

    private void openSheet(int p) {
        if (typingBar.getVisibility() == View.VISIBLE) closeTyping();
        boolean wasOpen = page != PAGE_NONE;
        showPage(p);
        if (wasOpen) return;
        scrim.setVisibility(View.VISIBLE);
        scrim.setAlpha(0f);
        scrim.animate().alpha(1f).setDuration(200).start();
        sheet.setVisibility(View.VISIBLE);
        sheet.setTranslationY(getResources().getDisplayMetrics().heightPixels);
        sheet.post(() -> {
            sheet.setTranslationY(sheet.getHeight());
            sheet.animate().translationY(0).setDuration(260).start();
        });
    }

    private void showPage(int p) {
        if (p != PAGE_CLASSIC) stopWatchingPairing();
        if (page == PAGE_NONE && p != PAGE_NONE && sheet.getVisibility() != View.VISIBLE) {
            page = p;
            openSheetChrome();
        }
        page = p;
        renderSheet();
        sheetScroll.scrollTo(0, 0);
    }

    /** Used when a page is shown without openSheet (e.g. setup started from a flow). */
    private void openSheetChrome() {
        scrim.setVisibility(View.VISIBLE);
        scrim.setAlpha(1f);
        sheet.setVisibility(View.VISIBLE);
        sheet.setTranslationY(0);
    }

    private void closeSheet() {
        // Pairing page closed while pairing, before it started, or after it timed out. (After a
        // successful pairing the link is running and connected, so this leaves it alone.)
        if (page == PAGE_BLE && !(remote.isRunning() && !remote.isSetup())) cancelBleSetup();
        stopWatchingPairing();
        page = PAGE_NONE;
        liveStatus = null;
        logView = null;
        scrim.animate().alpha(0f).setDuration(200).withEndAction(() -> scrim.setVisibility(View.GONE)).start();
        sheet.animate().translationY(sheet.getHeight()).setDuration(220)
                .withEndAction(() -> { if (page == PAGE_NONE) sheet.setVisibility(View.GONE); }).start();
    }

    private void renderSheet() {
        sheetBody.removeAllViews();
        liveStatus = null;
        logView = null;
        switch (page) {
            case PAGE_MENU: renderMenu(); break;
            case PAGE_SWITCH: renderSwitch(); break;
            case PAGE_MODEL: renderModel(); break;
            case PAGE_METHOD: renderMethod(); break;
            case PAGE_BLE: renderBle(); break;
            case PAGE_CLASSIC: renderClassic(); break;
            case PAGE_LOG: renderLog(); break;
            case PAGE_GOOGLE_TV: renderGoogleTv(); break;
            default: break;
        }
    }

    private void renderMenu() {
        shownReady = ready;
        shownRunning = remote.isRunning();
        Projector cur = saved();
        List<Projector> all = Projector.all(this);
        addTitle(host != null ? host.title : cur == null ? Texts.t("AUN Remote") : cur.title());
        liveStatus = addBody(shownStatus(remote.status()));

        if (host != null && cur == null && !remote.isSetup()) {
            // AUN Care, not paired yet (or forgotten): pair this projector.
            addButton(Texts.f("Pair %s", host.title), true, this::setUpHosted);
        } else if (cur != null && !ready && !remote.pairedOnPhone(cur)) {
            // Removed from the phone's Bluetooth list: waiting for it would never end.
            addButton(Texts.f("Pair %s again", cur.title()), true, () -> {
                if (cur.mode == Projector.BLE) startBleSetup(cur.model);
                else { setupModel = cur.model; showPage(PAGE_CLASSIC); }
            });
            addFoot(Texts.f("This phone no longer has %s paired (it was removed from the phone's Bluetooth list). On the projector, remove “AUN Remote” from its list too, then pair again.", cur.title()));
        } else if (cur != null && !ready) {
            addButton(Texts.t("Connect now"), true, () -> {
                if (remote.isRunning() && remote.active == remote.classic) {
                    remote.classic.connectNow();
                } else if (remote.isRunning() && remote.active == remote.ble) {
                    remote.ble.nudge();
                    Toast.makeText(this, Texts.t("If it doesn't connect in a few seconds: on the projector, open Bluetooth and select \"AUN Remote\"."),
                            Toast.LENGTH_LONG).show();
                } else {
                    connect(cur);
                }
            });
            if (cur.mode == Projector.BLE) {
                addFoot(Texts.t("Not connecting? On the projector, open Bluetooth and select “AUN Remote” in its paired list."));
            }
        }
        addSpace(12);
        // AUN Care: this projector only. The customer's other projectors have their own Remote
        // buttons in the app; there is no model list and nothing to add here.
        if (host == null) {
            if (all.size() > 1) addRow(Texts.t("Switch projector"), Texts.f("%d saved", all.size()), null, () -> showPage(PAGE_SWITCH));
            addRow(Texts.t("Add a projector"), Texts.t("Pair another AUN projector"), null, () -> showPage(PAGE_MODEL));
        }
        addRow(Texts.t("Touchpad tips"), Texts.t("How to move, click, scroll and drag"), null, () -> {
            closeSheet();
            setTouchpad(true);
            showTouchpadLesson();
        });
        addRow(Texts.t("Connection log"), Texts.t("For reporting a problem"), null, () -> showPage(PAGE_LOG));
        if (remote.isRunning()) {
            addRow(Texts.t("Disconnect"), Texts.t("Stops the remote until you connect again"), null, () -> {
                remote.stopAll();
                closeSheet();
            });
        }
        if (cur != null) {
            addRow(Texts.f("Forget %s", cur.title()), Texts.t("Remove it from this phone"), null, () -> new AlertDialog.Builder(this)
                    .setTitle(Texts.f("Forget %s?", cur.title()))
                    .setMessage(Texts.t("You'll need to pair it again to use it."))
                    .setPositiveButton(Texts.t("Forget"), (d, w) -> {
                        if (remote.current != null && remote.current.address.equals(cur.address)) remote.stopAll();
                        Projector.forget(this, cur);
                        remote.current = null;
                        refreshDevice();
                        renderSheet();
                    })
                    .setNegativeButton(Texts.t("Cancel"), null)
                    .show());
        }
        addFoot(Texts.t("AUN Remote") + " " + Remote.VERSION);
    }

    /**
     * Google TV models (A45 Pro, U001 Pro, U001): no AUN Remote, Google's own phone remote
     * instead (why: Projector.isCertified). Checked against Google's help (2026-12-06):
     *  - Google TV app (also the TV remote in Android's Quick Settings): Connect TV -> choose the
     *    TV -> enter the code shown on the TV -> Pair. Needs the same Wi-Fi; no Google account
     *    match needed. This is the main route.
     *  - Google Home: only lists devices already in the user's home, i.e. the projector set up in
     *    Google Home with the same Google account (TCL's help). So it's the second route only.
     * Google's pages confirm typing with the phone's keyboard; they don't promise voice from the
     * remote, so the screen doesn't either.
     */
    private void renderGoogleTv() {
        String m = setupModel == null ? Texts.t("Your projector") : setupModel;
        addTitle(Texts.f("%s has Google TV", m));
        addBody(Texts.t("Use Google's own phone remote for Google TV. It works over Wi-Fi, so there's no Bluetooth pairing, and you can type on the projector with your phone's keyboard."));
        addLabel(Texts.t("Phone and projector on the same Wi-Fi, then:"));
        addSteps(Texts.t("Open the Google TV app (or the TV remote in your phone's Quick Settings)."),
                Texts.t("Tap Connect TV and choose your projector."),
                Texts.t("Type the code shown on the projector screen, then tap Pair."));
        addButton(Texts.t("Open Google TV app"), true, () -> openApp(GOOGLE_TV));
        addFoot(Texts.t("Already use Google Home with the same Google account as the projector? Open it, tap the projector and use its remote."));
        addButton(Texts.t("Open Google Home"), false, () -> openApp(GOOGLE_HOME));
        addFoot(Texts.t("Focus is on the projector's own remote."));
        // AUN Care: there is nothing else here for this projector, so Back leaves the remote.
        addButton(Texts.t("Back"), false, () -> { if (host != null) finish(); else showPage(PAGE_MODEL); });
    }

    private void renderSwitch() {
        addTitle(Texts.t("Your projectors"));
        Projector cur = Projector.current(this);
        for (Projector p : Projector.all(this)) {
            boolean isCur = cur != null && cur.address.equals(p.address);
            addRow(p.title(), !remote.pairedOnPhone(p) ? Texts.t("No longer paired with this phone · tap to pair again")
                            : p.name + " · " + Texts.t(p.mode == Projector.BLE ? "pairs from projector" : "speaker-app pairing"),
                    isCur ? "✓" : null, () -> {
                        if (!remote.pairedOnPhone(p)) {
                            if (p.mode == Projector.BLE) startBleSetup(p.model);
                            else { setupModel = p.model; showPage(PAGE_CLASSIC); }
                            return;
                        }
                        closeSheet();
                        connect(p);
                    });
        }
        addButton(Texts.t("Back"), false, () -> showPage(PAGE_MENU));
    }

    private void renderModel() {
        addTitle(Texts.t("Add a projector"));
        addBody(Texts.t("Which model is it? The model name is on the box and on the label under the projector."));
        addSpace(8);
        for (String m : Projector.MODELS) {
            boolean ble = Projector.modeFor(m) == Projector.BLE;
            String how = Texts.t(Projector.isCertified(m) ? "Google TV · use Google's own phone remote"
                    : ble ? "Pairs from the projector's Bluetooth menu"
                    : "Pairs through the projector's Bluetooth Speaker app");
            addOption(m, how, () -> setUpModel(m));
        }
        addOption(Texts.t("Another model"), Texts.t("Choose how it pairs"), () -> showPage(PAGE_METHOD));
        if (Projector.current(this) != null) addButton(Texts.t("Cancel"), false, this::closeSheet);
    }

    private void renderMethod() {
        addTitle(Texts.t("How does it pair?"));
        addOption(Texts.t("Its Bluetooth menu can find my phone"), Texts.t("Like A32 Pro and U002 Pro"), () -> startBleSetup("Other"));
        addOption(Texts.t("It has a Bluetooth Speaker app"), Texts.t("Like A005 and A004 Pro"), () -> { setupModel = "Other"; showPage(PAGE_CLASSIC); });
        addButton(Texts.t("Back"), false, () -> showPage(PAGE_MODEL));
    }

    private void renderBle() {
        addTitle(Texts.t("Pair from the projector"));
        if (remote.pairedWrongWay()) {
            // Seen 2026-12-06 (A32 Pro): it paired with the phone as with a phone (listing it as
            // "Pixel 9", "Internet access" on the phone) and never used the remote.
            String phone = remote.phoneName();
            String proj = remote.wrongWayName();
            addBody(Texts.t("The projector paired with this phone as a phone, not as a remote, so the keys can't work. Undo that pairing on both, then try again:"));
            addSteps(Texts.f("On the projector: Bluetooth → “%s” → Unpair (or Forget).", phone == null ? Texts.t("your phone") : phone),
                    Texts.f("On this phone: Bluetooth settings → “%s” → Forget.", proj),
                    Texts.t("Close the phone's Bluetooth settings, come back here and tap Try again."));
            addButton(Texts.t("Open phone Bluetooth settings"), false,
                    () -> startActivity(new Intent(Settings.ACTION_BLUETOOTH_SETTINGS)));
            addButton(Texts.t("Try again"), true, () -> startBleSetup(setupModel));
            addButton(Texts.t("Cancel"), false, this::closeSheet);
            return;
        }
        addSteps(Texts.t("On the projector, open Settings → Bluetooth (remote & accessories) and search for devices."),
                Texts.t("Choose “AUN Remote” in the list."),
                Texts.t("If asked, accept the pairing on the phone and on the projector."));
        addSpace(8);
        liveStatus = addBody(shownStatus(remote.status()));
        liveStatus.setTextColor(getColor(R.color.remote_text));
        String candidate = remote.candidateName();
        if (candidate != null && !setupFailed) {
            // A projector paired with this phone before never asks to pair again.
            addSpace(8);
            addBody(Texts.f("“%s” is connected. It was paired with this phone before, so it won't ask to pair again. Is it your projector?", candidate));
            addButton(Texts.f("Yes, use “%s”", candidate), true, remote::adoptCandidate);
        }
        if (setupFailed) {
            addButton(Texts.t("Try again"), true, () -> startBleSetup(setupModel));
        } else {
            String stale = stalePairing(setupModel);
            if (stale != null) {
                // An old pairing with this projector makes it skip the remote pairing.
                addFoot(Texts.f("This phone is still paired with “%s”. If that is the projector you are pairing, forget it in the phone's Bluetooth settings first, and remove this phone from the projector's Bluetooth list.", stale));
                addButton(Texts.t("Open phone Bluetooth settings"), false,
                        () -> startActivity(new Intent(Settings.ACTION_BLUETOOTH_SETTINGS)));
            }
            addFoot(Texts.t("Keep this screen open while pairing. If the phone's own Bluetooth settings are open, the projector sees it as a phone instead of a remote."));
            addFoot(Texts.t("Only accept a pairing request that names your projector. If it names a laptop or another phone, tap Cancel."));
        }
        addButton(Texts.t("Cancel"), false, this::closeSheet);
    }

    /**
     * A device paired with this phone whose name contains the model ("A32 Pro-169A") and that is
     * not a working saved projector: probably an old pairing with the projector being set up.
     */
    private String stalePairing(String model) {
        if (model == null || "Other".equals(model) || adapter == null || !hasPermissions()) return null;
        String m = model.toLowerCase(Locale.US);
        try {
            for (BluetoothDevice d : adapter.getBondedDevices()) {
                String n = d.getName();
                if (n == null || !n.toLowerCase(Locale.US).contains(m)) continue;
                if (remote.savedFor(d) != null) continue; // a projector that already works here
                return n;
            }
        } catch (SecurityException ignored) {}
        return null;
    }

    private void renderClassic() {
        addTitle(Texts.t("Pair from your phone"));
        addSteps(Texts.t("On the projector, open the Bluetooth Speaker app."),
                Texts.t("Pair this phone with the projector (it's named like “Projector-XXXX”)."),
                Texts.t("Come back here. AUN Remote finds the projector by itself."));
        addButton(Texts.t("Open phone Bluetooth settings"), false,
                () -> startActivity(new Intent(Settings.ACTION_BLUETOOTH_SETTINGS)));
        addSpace(12);
        if (!hasPermissions() || adapter == null || !adapter.isEnabled()) {
            addBody(Texts.t("Bluetooth needs to be on and allowed."));
            addButton(Texts.t("Allow Bluetooth"), true, () -> withBluetooth(this::renderSheet));
            return;
        }
        // 1) A device paired while this page is open IS the projector, whatever it is called.
        //    Caught by the pairing broadcast, and again here on coming back from Bluetooth
        //    settings (phones that hold broadcasts back): it is not in the list taken on opening.
        watchNewPairing();
        List<BluetoothDevice> all = new ArrayList<>(adapter.getBondedDevices());
        List<BluetoothDevice> fresh = new ArrayList<>();
        for (BluetoothDevice d : all) if (!pairedAtOpen.contains(d.getAddress())) fresh.add(d);
        if (fresh.size() == 1) {
            BluetoothDevice d = fresh.get(0);
            main.post(() -> { if (page == PAGE_CLASSIC && bondWatch != null) pairedNow(d); });
        }
        // 2) Paired before: never hidden only for its name (some projectors carry neither
        //    "Projector" nor the model). Projector-like names first, the rest behind one row;
        //    with none, everything, earbuds / car kits / watches last (owner, 2026-12-11).
        List<BluetoothDevice> likely = new ArrayList<>(), rest = new ArrayList<>();
        for (BluetoothDevice d : all) {
            if (fresh.contains(d)) continue;
            (looksLikeProjector(d) ? likely : rest).add(d);
        }
        rest.sort((a, b) -> Integer.compare(unlikelyRank(a), unlikelyRank(b)));
        if (!fresh.isEmpty()) {
            addLabel(Texts.t("Just paired"));
            for (BluetoothDevice d : fresh) addDeviceRow(d, Texts.t("Looks like a projector"));
        }
        if (all.isEmpty()) {
            addLabel(Texts.t("Paired with this phone"));
            addBody(Texts.t("Nothing paired yet. Do step 2 first."));
        } else if (!likely.isEmpty()) {
            addLabel(Texts.t("Paired before? Choose it"));
            for (BluetoothDevice d : likely) addDeviceRow(d, Texts.t("Looks like a projector"));
            if (showAllPaired) for (BluetoothDevice d : rest) addDeviceRow(d, d.getAddress());
            else if (!rest.isEmpty()) {
                addRow(Texts.f("Show other paired devices (%d)", rest.size()),
                        Texts.t("If your projector has another name"), null, () -> {
                            showAllPaired = true;
                            keepScroll();
                        });
            }
        } else if (!rest.isEmpty()) {
            addLabel(Texts.t("Paired with this phone"));
            for (BluetoothDevice d : rest) addDeviceRow(d, d.getAddress());
        }
        addButton(Texts.t("Back"), false, () -> { if (host != null) closeSheet(); else showPage(PAGE_MODEL); });
    }

    private static String nameOf(BluetoothDevice d) {
        String n = null;
        try { n = d.getName(); } catch (SecurityException ignored) {}
        return n == null || n.trim().isEmpty() ? d.getAddress() : n;
    }

    private void addDeviceRow(BluetoothDevice d, String sub) {
        addRow(nameOf(d), sub, null, () -> pickClassic(d));
    }

    /** Paired while the page was open: this is the projector. */
    private void pairedNow(BluetoothDevice d) {
        Toast.makeText(this, Texts.f("Paired with %s. Connecting…", nameOf(d)), Toast.LENGTH_LONG).show();
        pickClassic(d);
    }

    private void pickClassic(BluetoothDevice d) {
        stopWatchingPairing();
        String n = nameOf(d);
        // Hosted: saved under this projector's serial, so its Remote button finds it.
        Projector p = new Projector(d.getAddress(), n, setupModel, Projector.CLASSIC, host == null ? "" : host.key);
        Projector.save(this, p);
        closeSheet();
        connect(p);
    }

    private boolean showAllPaired;
    private android.content.BroadcastReceiver bondWatch;
    /** Addresses already paired when the classic page opened: anything else is new. */
    private final java.util.Set<String> pairedAtOpen = new java.util.HashSet<>();

    /** While the classic pairing page is open: a device that finishes pairing is the projector. */
    private void watchNewPairing() {
        if (bondWatch != null) return;
        pairedAtOpen.clear();
        try {
            for (BluetoothDevice d : adapter.getBondedDevices()) pairedAtOpen.add(d.getAddress());
        } catch (SecurityException ignored) {}
        bondWatch = new android.content.BroadcastReceiver() {
            @Override public void onReceive(Context c, Intent i) {
                if (page != PAGE_CLASSIC || bondWatch == null) return;
                if (i.getIntExtra(BluetoothDevice.EXTRA_BOND_STATE, -1) != BluetoothDevice.BOND_BONDED) return;
                BluetoothDevice d = i.getParcelableExtra(BluetoothDevice.EXTRA_DEVICE);
                if (d == null || pairedAtOpen.contains(d.getAddress())) return;
                pairedNow(d);
            }
        };
        android.content.IntentFilter f = new android.content.IntentFilter(BluetoothDevice.ACTION_BOND_STATE_CHANGED);
        if (android.os.Build.VERSION.SDK_INT >= 33) registerReceiver(bondWatch, f, Context.RECEIVER_EXPORTED);
        else registerReceiver(bondWatch, f);
    }

    private void stopWatchingPairing() {
        showAllPaired = false;
        pairedAtOpen.clear();
        if (bondWatch == null) return;
        try { unregisterReceiver(bondWatch); } catch (IllegalArgumentException ignored) {}
        bondWatch = null;
    }

    private boolean looksLikeProjector(BluetoothDevice d) {
        String n = null;
        try { n = d.getName(); } catch (SecurityException ignored) {}
        if (n == null) return false;
        n = n.toLowerCase(Locale.US);
        String code = modelCode(setupModel);
        return n.contains("projector") || (code != null && n.contains(code));
    }

    /**
     * The part of a model name a projector's Bluetooth name may carry: "AUN A005" → "a005"
     * (finds "A005S-1A2B"), "A004 Pro" → "a004", "Other" → null. AUN Care sends the model
     * WITH "AUN " in front, so the whole name never matched.
     */
    static String modelCode(String model) {
        if (model == null) return null;
        for (String w : model.toLowerCase(Locale.US).split("[^a-z0-9]+")) {
            if (w.length() < 3 || "aun".equals(w)) continue;
            for (int i = 0; i < w.length(); i++) if (Character.isDigit(w.charAt(i))) return w;
        }
        return null;
    }

    /**
     * Sorting only, never hiding: 0 = could be a projector (speakers, unknown), 1 = phones and
     * computers (an Android projector may say it is one), 2 = earbuds, headsets, car kits,
     * watches, keyboards — what Bluetooth itself says the device is.
     */
    private static int unlikelyRank(BluetoothDevice d) {
        android.bluetooth.BluetoothClass c = null;
        try { c = d.getBluetoothClass(); } catch (SecurityException ignored) {}
        if (c == null) return 0;
        switch (c.getDeviceClass()) {
            case android.bluetooth.BluetoothClass.Device.AUDIO_VIDEO_WEARABLE_HEADSET:
            case android.bluetooth.BluetoothClass.Device.AUDIO_VIDEO_HEADPHONES:
            case android.bluetooth.BluetoothClass.Device.AUDIO_VIDEO_HANDSFREE:
            case android.bluetooth.BluetoothClass.Device.AUDIO_VIDEO_CAR_AUDIO:
                return 2;
            default:
                break;
        }
        switch (c.getMajorDeviceClass()) {
            case android.bluetooth.BluetoothClass.Device.Major.WEARABLE:
            case android.bluetooth.BluetoothClass.Device.Major.HEALTH:
            case android.bluetooth.BluetoothClass.Device.Major.TOY:
            case android.bluetooth.BluetoothClass.Device.Major.PERIPHERAL:
                return 2;
            case android.bluetooth.BluetoothClass.Device.Major.PHONE:
            case android.bluetooth.BluetoothClass.Device.Major.COMPUTER:
                return 1;
            default:
                return 0;
        }
    }

    private void keepScroll() {
        int y = sheetScroll.getScrollY();
        renderSheet();
        sheetScroll.post(() -> sheetScroll.scrollTo(0, y));
    }

    private void renderLog() {
        addTitle(Texts.t("Connection log"));
        logView = text(remote.logText(), 11, R.color.remote_muted, false);
        logView.setTypeface(Typeface.MONOSPACE);
        logView.setTextIsSelectable(true);
        logView.setBackgroundResource(R.drawable.remote_bg_log);
        logView.setPadding(px(12), px(12), px(12), px(12));
        sheetBody.addView(logView, lp(-1, -2, 8));
        LinearLayout b = row();
        b.addView(button(Texts.t("Copy"), true, () -> {
            ClipboardManager cm = (ClipboardManager) getSystemService(CLIPBOARD_SERVICE);
            cm.setPrimaryClip(ClipData.newPlainText("AUN Remote log", remote.logText()));
            Toast.makeText(this, Texts.t("Log copied"), Toast.LENGTH_SHORT).show();
        }), weight());
        b.addView(button(Texts.t("Back"), false, () -> showPage(PAGE_MENU)), weight());
        sheetBody.addView(b, lp(-1, -2, 8));
        sheetScroll.post(() -> sheetScroll.fullScroll(View.FOCUS_DOWN));
    }

    // ------------------------------------------------------------------ sheet building blocks

    private int px(float v) { return (int) (v * dp + 0.5f); }

    private LinearLayout.LayoutParams lp(int w, int h, int topDp) {
        LinearLayout.LayoutParams l = new LinearLayout.LayoutParams(w, h);
        l.topMargin = px(topDp);
        return l;
    }

    private LinearLayout.LayoutParams weight() {
        LinearLayout.LayoutParams l = new LinearLayout.LayoutParams(0, ViewGroup.LayoutParams.WRAP_CONTENT, 1f);
        l.setMarginStart(px(4));
        l.setMarginEnd(px(4));
        return l;
    }

    private LinearLayout row() {
        LinearLayout r = new LinearLayout(this);
        r.setOrientation(LinearLayout.HORIZONTAL);
        return r;
    }

    private TextView text(String s, float sp, int color, boolean medium) {
        TextView t = new TextView(this);
        t.setText(s);
        t.setTextSize(sp);
        t.setTextColor(getColor(color));
        t.setTypeface(medium ? Fonts.semibold(this) : Fonts.regular(this));
        return t;
    }

    private void addTitle(String s) {
        TextView t = text(s, 22, R.color.remote_text, true);
        t.setPadding(px(4), 0, px(4), 0);
        sheetBody.addView(t, lp(-1, -2, 4));
    }

    private TextView addBody(String s) {
        TextView t = text(s, 15, R.color.remote_muted, false);
        t.setLineSpacing(0, 1.2f);
        t.setPadding(px(4), 0, px(4), 0);
        sheetBody.addView(t, lp(-1, -2, 6));
        return t;
    }

    private void addLabel(String s) {
        TextView t = text(s, 13, R.color.remote_muted, true);
        t.setPadding(px(4), 0, px(4), 0);
        sheetBody.addView(t, lp(-1, -2, 16));
    }

    private void addFoot(String s) {
        TextView t = text(s, 12, R.color.remote_muted, false);
        t.setPadding(px(4), 0, px(4), 0);
        sheetBody.addView(t, lp(-1, -2, 16));
    }

    private void addSpace(int h) {
        sheetBody.addView(new View(this), lp(-1, px(h), 0));
    }

    private void addSteps(String... steps) {
        for (int i = 0; i < steps.length; i++) {
            LinearLayout r = new LinearLayout(this);
            r.setOrientation(LinearLayout.HORIZONTAL);
            TextView n = text(String.valueOf(i + 1), 14, R.color.remote_on_light, true);
            n.setGravity(Gravity.CENTER);
            n.setBackgroundResource(R.drawable.remote_dot);
            n.setBackgroundTintList(ColorStateList.valueOf(getColor(R.color.remote_light)));
            r.addView(n, new LinearLayout.LayoutParams(px(26), px(26)));
            TextView t = text(steps[i], 15, R.color.remote_text, false);
            t.setLineSpacing(0, 1.15f);
            LinearLayout.LayoutParams tl = new LinearLayout.LayoutParams(0, -2, 1f);
            tl.setMarginStart(px(12));
            r.addView(t, tl);
            r.setPadding(px(4), 0, px(4), 0);
            sheetBody.addView(r, lp(-1, -2, 14));
        }
    }

    private void addRow(String title, String sub, String value, Runnable click) {
        LinearLayout r = new LinearLayout(this);
        r.setOrientation(LinearLayout.HORIZONTAL);
        r.setGravity(Gravity.CENTER_VERTICAL);
        r.setMinimumHeight(px(56));
        r.setPadding(px(12), px(10), px(12), px(10));
        if (click != null) {
            r.setBackgroundResource(R.drawable.remote_bg_row);
            r.setOnClickListener(v -> click.run());
        }
        LinearLayout texts = new LinearLayout(this);
        texts.setOrientation(LinearLayout.VERTICAL);
        texts.addView(text(title, 16, R.color.remote_text, false));
        if (sub != null) texts.addView(text(sub, 13, R.color.remote_muted, false));
        r.addView(texts, new LinearLayout.LayoutParams(0, -2, 1f));
        if (value != null) {
            TextView v = text(value, 14, R.color.remote_muted, true);
            v.setPadding(px(12), 0, 0, 0);
            r.addView(v);
        }
        sheetBody.addView(r, lp(-1, -2, 0));
    }

    private void addOption(String title, String sub, Runnable click) {
        LinearLayout o = new LinearLayout(this);
        o.setOrientation(LinearLayout.VERTICAL);
        o.setBackgroundResource(R.drawable.remote_bg_option);
        o.setPadding(px(18), px(14), px(18), px(14));
        o.addView(text(title, 17, R.color.remote_text, true));
        TextView s = text(sub, 13, R.color.remote_muted, false);
        o.addView(s);
        o.setOnClickListener(v -> click.run());
        sheetBody.addView(o, lp(-1, -2, 8));
    }

    private void addButton(String label, boolean primary, Runnable click) {
        sheetBody.addView(button(label, primary, click), lp(-1, -2, 12));
    }

    private TextView button(String label, boolean primary, Runnable click) {
        TextView b = text(label, 15, primary ? R.color.remote_on_accent : R.color.remote_text, true);
        b.setGravity(Gravity.CENTER);
        b.setMinHeight(px(48));
        b.setPadding(px(12), px(8), px(12), px(8));
        b.setBackgroundResource(primary ? R.drawable.remote_bg_button : R.drawable.remote_bg_button_tonal);
        b.setOnClickListener(v -> {
            v.performHapticFeedback(HapticFeedbackConstants.VIRTUAL_KEY);
            click.run();
        });
        return b;
    }

    private String versionName() {
        try {
            return getPackageManager().getPackageInfo(getPackageName(), 0).versionName;
        } catch (Exception e) {
            return "?";
        }
    }
}
