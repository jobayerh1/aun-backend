package bd.com.aunprojector.keyinspector;

import android.accessibilityservice.AccessibilityService;
import android.view.KeyEvent;
import android.view.accessibility.AccessibilityEvent;
import android.view.accessibility.AccessibilityWindowInfo;

import java.util.List;

/**
 * Key watcher. An accessibility service that asks for key filtering receives keys before Android's
 * own handling (Home, apps, the focus screen), so it sees keys that never reach a normal app.
 * It also notes which screen or window opens, which shows WHAT handles the Focus key.
 *
 * It never changes a key, except during the 15-second trap test the person starts on screen.
 */
public class KeyWatchService extends AccessibilityService {

    private String lastWindows = "";

    @Override
    protected void onServiceConnected() {
        KeyLog.watcherOn = true;
        KeyLog.line("Key watcher is ON.");
    }

    @Override
    public boolean onUnbind(android.content.Intent intent) {
        KeyLog.watcherOn = false;
        KeyLog.trapUntil = 0;
        KeyLog.line("Key watcher is OFF.");
        return super.onUnbind(intent);
    }

    @Override
    protected boolean onKeyEvent(KeyEvent e) {
        KeyLog.key(e, KeyLog.WATCHER);
        if (System.currentTimeMillis() >= KeyLog.trapUntil) return false;
        int c = e.getKeyCode();
        // Never hold back power: the projector must always be able to turn off.
        if (c == KeyEvent.KEYCODE_POWER || c == KeyEvent.KEYCODE_SLEEP || c == KeyEvent.KEYCODE_WAKEUP) return false;
        return true; // trap test: Android never gets this key
    }

    @Override
    public void onAccessibilityEvent(AccessibilityEvent ev) {
        if (ev.getEventType() == AccessibilityEvent.TYPE_WINDOW_STATE_CHANGED) {
            KeyLog.line("screen: " + ev.getPackageName() + " / " + ev.getClassName());
        } else if (ev.getEventType() == AccessibilityEvent.TYPE_WINDOWS_CHANGED) {
            String w = windows();
            if (!w.equals(lastWindows)) {
                lastWindows = w;
                KeyLog.line("windows: " + w);
            }
        }
    }

    private String windows() {
        StringBuilder b = new StringBuilder();
        try {
            List<AccessibilityWindowInfo> list = getWindows();
            for (AccessibilityWindowInfo w : list) {
                if (b.length() > 0) b.append(" | ");
                CharSequence t = w.getTitle();
                b.append(typeName(w.getType())).append(':').append(t == null ? "?" : t);
                if (w.getRoot() != null && w.getRoot().getPackageName() != null) {
                    b.append(" (").append(w.getRoot().getPackageName()).append(')');
                }
            }
        } catch (RuntimeException ex) {
            b.append("(couldn't read: ").append(ex.getMessage()).append(')');
        }
        return b.toString();
    }

    private static String typeName(int t) {
        switch (t) {
            case AccessibilityWindowInfo.TYPE_APPLICATION: return "app";
            case AccessibilityWindowInfo.TYPE_SYSTEM: return "system";
            case AccessibilityWindowInfo.TYPE_INPUT_METHOD: return "keyboard";
            case AccessibilityWindowInfo.TYPE_ACCESSIBILITY_OVERLAY: return "overlay";
            case AccessibilityWindowInfo.TYPE_SPLIT_SCREEN_DIVIDER: return "divider";
            default: return "type" + t;
        }
    }

    @Override
    public void onInterrupt() {}

    @Override
    public void onDestroy() {
        KeyLog.watcherOn = false;
        KeyLog.trapUntil = 0;
        super.onDestroy();
    }
}
