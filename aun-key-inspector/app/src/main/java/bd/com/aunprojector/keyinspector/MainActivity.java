package bd.com.aunprojector.keyinspector;

import android.app.Activity;
import android.app.AlertDialog;
import android.content.ActivityNotFoundException;
import android.content.Intent;
import android.content.pm.PackageManager;
import android.graphics.Typeface;
import android.os.Build;
import android.os.Bundle;
import android.os.Handler;
import android.os.Looper;
import android.provider.Settings;
import android.view.KeyEvent;
import android.view.View;
import android.view.WindowManager;
import android.widget.Button;
import android.widget.LinearLayout;
import android.widget.ScrollView;
import android.widget.TextView;
import android.widget.Toast;

/**
 * Projector screen. Press any key on the ORIGINAL remote (Focus especially) and it shows what
 * Android received: key name, key code, scan code (the Linux code the IR driver produced) and the
 * input device. With the key watcher on it also catches keys the system uses up before any app,
 * and which screen opens afterwards.
 */
public class MainActivity extends Activity implements KeyLog.Listener {

    private final Handler main = new Handler(Looper.getMainLooper());
    private TextView watcher, bigKey, keyDetail, keyWho, history;
    private Button trapButton;
    private long lastBack;
    private int watcherDownCode = -1;
    private boolean screenGotIt;

    private final Runnable watcherOnly = () -> {
        if (!screenGotIt && keyWho != null) {
            keyWho.setText("Seen ONLY by the key watcher: Android used this key before any app got it.");
            keyWho.setTextColor(Ui.WARN);
        }
    };

    private final Runnable trapTick = new Runnable() {
        @Override public void run() {
            long left = KeyLog.trapUntil - System.currentTimeMillis();
            if (left > 0) {
                trapButton.setText("TRAP ON: " + ((left + 999) / 1000) + " s. Press Focus now!");
                main.postDelayed(this, 250);
            } else {
                trapButton.setText("Trap test (15 s)");
                KeyLog.line("Trap test finished. Did the lens move while it was on? Write that down.");
            }
        }
    };

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        getWindow().addFlags(WindowManager.LayoutParams.FLAG_KEEP_SCREEN_ON);
        setContentView(build());
        KeyLog.line("App opened (" + version() + "). Press keys on the projector's own remote.");
    }

    @Override
    protected void onResume() {
        super.onResume();
        KeyLog.listener = this;
        history.setText(newestFirst(KeyLog.all()));
        refreshWatcher();
        if (KeyLog.trapUntil > System.currentTimeMillis()) main.post(trapTick);
    }

    @Override
    protected void onPause() {
        if (KeyLog.listener == this) KeyLog.listener = null;
        main.removeCallbacks(trapTick);
        super.onPause();
    }

    private View build() {
        int p = Ui.dp(this, 28);
        LinearLayout root = new LinearLayout(this);
        root.setOrientation(LinearLayout.HORIZONTAL);
        root.setBackgroundColor(Ui.BG);
        root.setPadding(p, p, p, p);

        // ---- left: controls
        LinearLayout left = new LinearLayout(this);
        left.setOrientation(LinearLayout.VERTICAL);
        left.addView(Ui.text(this, "AUN Key Inspector", 24, Ui.TEXT, true));
        left.addView(Ui.text(this, version() + " · test tool", 13, Ui.MUTED, false));
        watcher = Ui.text(this, "", 15, Ui.MUTED, true);
        watcher.setPadding(0, Ui.dp(this, 14), 0, Ui.dp(this, 10));
        left.addView(watcher);

        Button watch = Ui.button(this, "Key watcher settings", this::openAccessibility);
        trapButton = Ui.button(this, "Trap test (15 s)", this::startTrap);
        Button report = Ui.button(this, "Show projector report", () -> startActivity(new Intent(this, ReportActivity.class)));
        Button save = Ui.button(this, "Save report (USB drive or projector)", this::saveReport);
        Button clear = Ui.button(this, "Clear the list", () -> {
            KeyLog.clear();
            history.setText("");
        });
        for (Button b : new Button[]{watch, trapButton, report, save, clear}) {
            LinearLayout.LayoutParams lp = new LinearLayout.LayoutParams(-1, -2);
            lp.bottomMargin = Ui.dp(this, 8);
            left.addView(b, lp);
        }
        TextView help = Ui.text(this,
                "1. Turn the key watcher on.\n"
                        + "2. Press FOCUS + and FOCUS − on the original remote, then its other keys.\n"
                        + "3. Trap test: press Focus while it runs. Does the lens still move?\n"
                        + "4. Save the report and send the file to AUN.\n\n"
                        + "Press BACK twice to exit.", 13, Ui.MUTED, false);
        help.setPadding(0, Ui.dp(this, 8), 0, 0);
        left.addView(help);
        ScrollView leftScroll = new ScrollView(this);
        leftScroll.addView(left);
        root.addView(leftScroll, new LinearLayout.LayoutParams(Ui.dp(this, 330), -1));

        // ---- right: the last key, big, and the history
        LinearLayout right = new LinearLayout(this);
        right.setOrientation(LinearLayout.VERTICAL);
        right.setPadding(Ui.dp(this, 24), Ui.dp(this, 18), Ui.dp(this, 24), Ui.dp(this, 18));
        right.setBackground(Ui.box(this, Ui.SURFACE, Ui.SURFACE, 1));
        right.addView(Ui.text(this, "LAST KEY", 12, Ui.MUTED, true));
        bigKey = Ui.text(this, "Press a key on the remote", 30, Ui.TEXT, true);
        right.addView(bigKey);
        keyDetail = Ui.text(this, "", 16, Ui.ACCENT, false);
        right.addView(keyDetail);
        keyWho = Ui.text(this, "", 14, Ui.MUTED, false);
        keyWho.setPadding(0, Ui.dp(this, 4), 0, Ui.dp(this, 12));
        right.addView(keyWho);
        history = Ui.text(this, "", 12, Ui.MUTED, false);
        history.setTypeface(Typeface.MONOSPACE);
        ScrollView hs = new ScrollView(this);
        hs.setFocusable(false);
        hs.addView(history);
        right.addView(hs, new LinearLayout.LayoutParams(-1, 0, 1));
        LinearLayout.LayoutParams rlp = new LinearLayout.LayoutParams(0, -1, 1);
        rlp.leftMargin = Ui.dp(this, 24);
        root.addView(right, rlp);

        watch.post(watch::requestFocus);
        return root;
    }

    // ------------------------------------------------------------------ keys

    @Override
    public boolean dispatchKeyEvent(KeyEvent e) {
        KeyLog.key(e, KeyLog.SCREEN);
        if (e.getKeyCode() == KeyEvent.KEYCODE_BACK) {
            if (e.getAction() == KeyEvent.ACTION_UP) {
                long now = System.currentTimeMillis();
                if (now - lastBack < 1500) finish();
                else Toast.makeText(this, "Press BACK again to exit", Toast.LENGTH_SHORT).show();
                lastBack = now;
            }
            return true;
        }
        return super.dispatchKeyEvent(e);
    }

    @Override
    public void onKey(KeyEvent e, String via, String line) {
        prepend(line);
        if (e.getAction() != KeyEvent.ACTION_DOWN || e.getRepeatCount() > 0) return;
        bigKey.setText(KeyEvent.keyCodeToString(e.getKeyCode()));
        keyDetail.setText("key code " + e.getKeyCode() + "   ·   scan code " + e.getScanCode()
                + "   ·   device " + KeyLog.deviceText(e.getDeviceId()));
        if (KeyLog.WATCHER.equals(via)) {
            watcherDownCode = e.getKeyCode();
            screenGotIt = false;
            keyWho.setText("Seen by the key watcher…");
            keyWho.setTextColor(Ui.MUTED);
            main.removeCallbacks(watcherOnly);
            main.postDelayed(watcherOnly, 400);
        } else {
            boolean both = e.getKeyCode() == watcherDownCode;
            screenGotIt = true;
            watcherDownCode = -1;
            keyWho.setText(both ? "Seen by the key watcher and reached this app (a normal key)."
                    : "Reached this app.");
            keyWho.setTextColor(Ui.OK);
        }
    }

    @Override
    public void onLine(String line) {
        prepend(line);
        refreshWatcher();
    }

    private void prepend(String line) {
        CharSequence old = history.getText();
        if (old.length() > 30_000) old = old.subSequence(0, 30_000);
        history.setText(line + "\n" + old);
    }

    private static String newestFirst(String all) {
        String[] l = all.split("\n");
        StringBuilder b = new StringBuilder();
        for (int i = l.length - 1; i >= 0; i--) b.append(l[i]).append('\n');
        return b.toString();
    }

    // ------------------------------------------------------------------ actions

    private void refreshWatcher() {
        watcher.setText(KeyLog.watcherOn ? "● Key watcher ON" : "○ Key watcher OFF");
        watcher.setTextColor(KeyLog.watcherOn ? Ui.OK : Ui.WARN);
    }

    private void openAccessibility() {
        try {
            startActivity(new Intent(Settings.ACTION_ACCESSIBILITY_SETTINGS));
            Toast.makeText(this, "Find “AUN Key Inspector” and turn it on. Turn it off again after the test.",
                    Toast.LENGTH_LONG).show();
        } catch (ActivityNotFoundException | SecurityException e) {
            String svc = getPackageName() + "/.KeyWatchService";
            new AlertDialog.Builder(this)
                    .setTitle("No accessibility settings on this projector")
                    .setMessage("Turn the key watcher on from a computer with USB debugging (adb):\n\n"
                            + "adb shell settings put secure enabled_accessibility_services " + svc + "\n"
                            + "adb shell settings put secure accessibility_enabled 1\n\n"
                            + "Turn it off afterwards:\n"
                            + "adb shell settings delete secure enabled_accessibility_services\n\n"
                            + "Without it, this screen still shows every key that reaches the app.")
                    .setPositiveButton("OK", null)
                    .show();
        }
    }

    private void startTrap() {
        if (!KeyLog.watcherOn) {
            Toast.makeText(this, "Turn the key watcher on first.", Toast.LENGTH_LONG).show();
            return;
        }
        KeyLog.trapUntil = System.currentTimeMillis() + 15_000;
        KeyLog.line("Trap test started: for 15 s Android gets NO keys (except power). Press Focus.");
        main.removeCallbacks(trapTick);
        main.post(trapTick);
    }

    private void saveReport() {
        if (Build.VERSION.SDK_INT < 29
                && checkSelfPermission(android.Manifest.permission.WRITE_EXTERNAL_STORAGE) != PackageManager.PERMISSION_GRANTED) {
            requestPermissions(new String[]{android.Manifest.permission.WRITE_EXTERNAL_STORAGE}, 1);
            return;
        }
        Toast.makeText(this, "Making the report…", Toast.LENGTH_SHORT).show();
        new Thread(() -> {
            String r = Report.build(this);
            main.post(() -> { if (!isFinishing()) Exporter.choose(this, r); });
        }).start();
    }

    @Override
    protected void onActivityResult(int requestCode, int resultCode, Intent data) {
        super.onActivityResult(requestCode, resultCode, data);
        Exporter.onResult(this, requestCode, resultCode, data);
    }

    @Override
    public void onRequestPermissionsResult(int requestCode, String[] permissions, int[] results) {
        super.onRequestPermissionsResult(requestCode, permissions, results);
        if (results.length > 0 && results[0] == PackageManager.PERMISSION_GRANTED) saveReport();
    }

    private String version() {
        try {
            return "v" + getPackageManager().getPackageInfo(getPackageName(), 0).versionName;
        } catch (PackageManager.NameNotFoundException e) {
            return "";
        }
    }
}
