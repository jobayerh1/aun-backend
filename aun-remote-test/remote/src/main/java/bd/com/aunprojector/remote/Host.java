package bd.com.aunprojector.remote;

import android.content.Intent;

import java.util.regex.Pattern;

/**
 * The remote opened by AUN Care for ONE of the customer's projectors ("hosted").
 *
 * AUN Care knows the customer's projectors and, per projector model, how it pairs and which extra
 * keys it has: that comes from the website (AUN App → Phone remote), matched to the projector by
 * its serial, never by its name. The remote then:
 *  - works only with THIS projector: no model list, no "add another projector", no switching;
 *    its pairing is remembered under {@link #key} (the serial), so a customer with two projectors
 *    (even of the same model) gets the right one from each projector's own Remote button;
 *  - takes keys ONLY to that projector, even if another paired projector reconnects by itself;
 *  - shows AUN Care's language.
 *
 * Without these extras (the standalone test app) everything works as before, from Projector.MODELS
 * and ModelKeys.
 */
final class Host {

    static final String EXTRA_KEY = "bd.com.aunprojector.remote.HOST_KEY";
    static final String EXTRA_TITLE = "bd.com.aunprojector.remote.HOST_TITLE";
    static final String EXTRA_LABEL = "bd.com.aunprojector.remote.HOST_LABEL";
    static final String EXTRA_MODE = "bd.com.aunprojector.remote.HOST_MODE";
    static final String EXTRA_MENU = "bd.com.aunprojector.remote.HOST_MENU";
    static final String EXTRA_INPUT = "bd.com.aunprojector.remote.HOST_INPUT";
    static final String EXTRA_FOCUS_IN = "bd.com.aunprojector.remote.HOST_FOCUS_IN";
    static final String EXTRA_FOCUS_OUT = "bd.com.aunprojector.remote.HOST_FOCUS_OUT";
    static final String EXTRA_LANG = "bd.com.aunprojector.remote.LANG";

    /** How the projector pairs. */
    static final String BLE = "ble", CLASSIC = "classic", GOOGLE_TV = "google_tv";

    /** The projector's own id in the host app (its serial). */
    final String key;
    /** What the customer calls it: the model ("A32 Pro"). */
    final String title;
    /** A short second line to tell two of the same model apart ("…3329"), or "". */
    final String label;
    final String mode;
    final ModelKeys keys;

    private Host(String key, String title, String label, String mode, ModelKeys keys) {
        this.key = key;
        this.title = title;
        this.label = label;
        this.mode = mode;
        this.keys = keys;
    }

    /** The hosted projector from an intent, or null (standalone use, or nothing usable). */
    static Host from(Intent i) {
        if (i == null) return null;
        String key = clean(i.getStringExtra(EXTRA_KEY), 64);
        String mode = i.getStringExtra(EXTRA_MODE);
        if (key.isEmpty() || !(BLE.equals(mode) || CLASSIC.equals(mode) || GOOGLE_TV.equals(mode))) return null;
        String title = clean(i.getStringExtra(EXTRA_TITLE), 40);
        return new Host(key, title.isEmpty() ? "Projector" : title, clean(i.getStringExtra(EXTRA_LABEL), 24), mode,
                ModelKeys.of(spec(i.getStringExtra(EXTRA_FOCUS_IN)), spec(i.getStringExtra(EXTRA_FOCUS_OUT)),
                        spec(i.getStringExtra(EXTRA_INPUT)), spec(i.getStringExtra(EXTRA_MENU))));
    }

    int linkMode() { return CLASSIC.equals(mode) ? Projector.CLASSIC : Projector.BLE; }

    // ------------------------------------------------------------------ remembered

    private static final String PREF_LAST = "host_last";
    /** Set once AUN Care has opened the remote: from then on it never runs without a host. */
    static final String PREF_HOSTED_APP = "hosted_app";

    /** Puts this projector on an intent (the notification reopens the same one). */
    Intent put(Intent i) {
        i.putExtra(EXTRA_KEY, key).putExtra(EXTRA_TITLE, title).putExtra(EXTRA_LABEL, label).putExtra(EXTRA_MODE, mode);
        if (keys.menu != null) i.putExtra(EXTRA_MENU, keys.menu);
        if (keys.input != null) i.putExtra(EXTRA_INPUT, keys.input);
        if (keys.focusIn != null) i.putExtra(EXTRA_FOCUS_IN, keys.focusIn);
        if (keys.focusOut != null) i.putExtra(EXTRA_FOCUS_OUT, keys.focusOut);
        i.putExtra(EXTRA_LANG, Texts.lang());
        return i;
    }

    void remember(android.content.Context c) {
        String[] f = {key, title, label, mode, n(keys.menu), n(keys.input), n(keys.focusIn), n(keys.focusOut)};
        Projector.prefs(c).edit().putString(PREF_LAST, android.text.TextUtils.join("\t", f))
                .putBoolean(PREF_HOSTED_APP, true).apply();
    }

    /** The projector the host opened the remote for last, or null. */
    static Host last(android.content.Context c) {
        String raw = Projector.prefs(c).getString(PREF_LAST, null);
        if (raw == null) return null;
        String[] f = raw.split("\t", -1);
        if (f.length < 8) return null;
        Intent i = new Intent().putExtra(EXTRA_KEY, f[0]).putExtra(EXTRA_TITLE, f[1]).putExtra(EXTRA_LABEL, f[2])
                .putExtra(EXTRA_MODE, f[3]).putExtra(EXTRA_MENU, f[4]).putExtra(EXTRA_INPUT, f[5])
                .putExtra(EXTRA_FOCUS_IN, f[6]).putExtra(EXTRA_FOCUS_OUT, f[7]);
        return from(i);
    }

    /** The projector opened last left the customer's list: the notification must not reopen it. */
    static void forgetLast(android.content.Context c) {
        Projector.prefs(c).edit().remove(PREF_LAST).apply();
    }

    static boolean isHostedApp(android.content.Context c) {
        return Projector.prefs(c).getBoolean(PREF_HOSTED_APP, false);
    }

    private static String n(String s) { return s == null ? "" : s; }

    boolean isGoogleTv() { return GOOGLE_TV.equals(mode); }

    // Keyboard usages the phone's keyboard can send (Hid.REPORT_MAP: 0x00-0x73), consumer 0x000-0x3FF.
    private static final Pattern KEYBOARD = Pattern.compile("k:([0-6][0-9A-F]|7[0-3])");
    private static final Pattern CONSUMER = Pattern.compile("c:0[0-3][0-9A-F]{2}");

    /**
     * A key spec from the website, or null when it is empty or outside what the phone's keyboard
     * description can send (such a key would do nothing, or something else, on the projector).
     */
    static String spec(String s) {
        if (s == null) return null;
        s = s.trim().toUpperCase(java.util.Locale.US).replace("K:", "k:").replace("C:", "c:");
        if (KEYBOARD.matcher(s).matches() || CONSUMER.matcher(s).matches()) return s;
        return null;
    }

    private static String clean(String s, int max) {
        if (s == null) return "";
        s = s.replace('\t', ' ').replace('\n', ' ').trim();
        return s.length() > max ? s.substring(0, max) : s;
    }
}
