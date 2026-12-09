package bd.com.aunprojector.keyinspector;

import android.view.InputDevice;
import android.view.KeyEvent;

import java.text.SimpleDateFormat;
import java.util.ArrayDeque;
import java.util.Date;
import java.util.Locale;

/**
 * Everything seen this session, shared by the screen and the key watcher (same process, main
 * thread only). Nothing is written to disk unless the report is saved.
 */
final class KeyLog {

    interface Listener {
        /** A key event; via is "screen" (reached this app) or "watcher" (seen before Android acted). */
        void onKey(KeyEvent e, String via, String line);
        void onLine(String line);
    }

    static final String SCREEN = "screen", WATCHER = "watcher";

    private static final int MAX = 400;
    private static final ArrayDeque<String> lines = new ArrayDeque<>();
    private static final SimpleDateFormat time = new SimpleDateFormat("HH:mm:ss.SSS", Locale.US);
    static Listener listener;

    /** Key watcher state, for the screen to show. */
    static boolean watcherOn;
    /** Until this time (ms) the key watcher swallows every key except power: the "trap test". */
    static long trapUntil;

    private KeyLog() {}

    static void key(KeyEvent e, String via) {
        String line = stamp() + describe(e, via);
        add(line);
        if (listener != null) listener.onKey(e, via, line);
    }

    static void line(String s) {
        String line = stamp() + s;
        add(line);
        if (listener != null) listener.onLine(line);
    }

    static synchronized void clear() { lines.clear(); }

    static synchronized String all() {
        StringBuilder b = new StringBuilder();
        for (String l : lines) b.append(l).append('\n');
        return b.toString();
    }

    private static synchronized void add(String l) {
        lines.addLast(l);
        while (lines.size() > MAX) lines.removeFirst();
    }

    private static String stamp() { return time.format(new Date()) + "  "; }

    static String describe(KeyEvent e, String via) {
        String action = e.getAction() == KeyEvent.ACTION_DOWN ? "DOWN"
                : e.getAction() == KeyEvent.ACTION_UP ? "UP  " : "MULT";
        StringBuilder b = new StringBuilder();
        b.append('[').append(via).append("] ").append(action).append(' ')
                .append(KeyEvent.keyCodeToString(e.getKeyCode()))
                .append("  code=").append(e.getKeyCode())
                .append("  scan=").append(e.getScanCode());
        if (e.getRepeatCount() > 0) b.append("  repeat=").append(e.getRepeatCount());
        if (e.getMetaState() != 0) b.append("  meta=0x").append(Integer.toHexString(e.getMetaState()));
        b.append("  flags=0x").append(Integer.toHexString(e.getFlags()));
        b.append("  src=0x").append(Integer.toHexString(e.getSource()));
        b.append("  dev=").append(deviceText(e.getDeviceId()));
        return b.toString();
    }

    static String deviceText(int id) {
        InputDevice d = InputDevice.getDevice(id);
        if (d == null) return id + " (unknown)";
        return String.format(Locale.US, "%d \"%s\" vendor=0x%04x product=0x%04x",
                id, d.getName(), d.getVendorId(), d.getProductId());
    }
}
