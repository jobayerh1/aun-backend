package bd.com.aunprojector.remote;

import android.content.Context;
import android.content.SharedPreferences;

import java.util.ArrayList;
import java.util.List;

/**
 * A projector this phone has been set up with, and how to reach it.
 *
 * Two ways in, decided by the model (owner's tests, 2026-12-05):
 *   BLE     - the projector's own Bluetooth menu finds the phone as a remote (A32 Pro, U002 Pro)
 *   CLASSIC - pair through the projector's Bluetooth Speaker app, then the phone calls it as a
 *             keyboard (A005, A004 Pro)
 * Google TV models (A45 Pro, U001 Pro, U001) don't use AUN Remote at all: see isCertified.
 */
@android.annotation.TargetApi(26)
final class Projector {

    static final int BLE = 1, CLASSIC = 2;

    /** Every model we sell, and which way each one connects. */
    static final String[] MODELS = {"A45 Pro", "U001 Pro", "U001", "A32 Pro", "U002 Pro", "A004 Pro", "A005"};

    /**
     * Google TV certified (U001 = the former model, same platform). AUN Remote is NOT offered for
     * them: the customer is sent to the Google Home app's remote (owner decision 2026-12-06).
     * Why it can't work (A45 Pro tests, 2026-12-06):
     *  - Google TV's "Pair remote or accessory" list only shows devices whose Bluetooth class is
     *    a remote / keyboard / mouse / gamepad (TvSettings InputDeviceCriteria). A phone app can't
     *    set that class: the BLE Appearance field has no Android API, the HID service alone gives
     *    "peripheral, no type" (filtered out), and the phone's classic class is "phone".
     *  - Paired from the phone instead, the projector accepts the classic keyboard link and drops
     *    it within a second, every time (not in AOSP's code; Google TV / Skyworth side).
     */
    static boolean isCertified(String model) {
        return "A45 Pro".equals(model) || "U001 Pro".equals(model) || "U001".equals(model);
    }

    static int modeFor(String model) {
        if (isCertified(model)) return 0; // no Bluetooth remote: Google Home
        if ("A32 Pro".equals(model) || "U002 Pro".equals(model)) return BLE;
        if ("A004 Pro".equals(model) || "A005".equals(model)) return CLASSIC;
        return 0; // unknown: the setup asks
    }

    final String address;
    final String name;
    final String model;
    final int mode;
    /**
     * The host app's id for this projector (AUN Care: its serial), or "" in the standalone test
     * app. A customer's two projectors, even of the same model, are told apart by it.
     */
    final String key;

    Projector(String address, String name, String model, int mode) {
        this(address, name, model, mode, "");
    }

    Projector(String address, String name, String model, int mode, String key) {
        this.address = address;
        this.name = name == null || name.isEmpty() ? model : name;
        this.model = model == null ? "Projector" : model;
        this.mode = mode;
        this.key = key == null ? "" : key;
    }

    /** What the top bar shows: the model, which is what the customer knows it by. */
    String title() { return model == null || "Other".equals(model) ? name : model; }

    // ------------------------------------------------------------------ storage

    /** Own preferences file, so it can never clash with the host app's (AUN Care) settings. */
    private static final String PREFS = "aun_remote";
    /** Test builds up to 0.6.x kept everything in "remote"; moved over once. */
    private static final String OLD_PREFS = "remote";
    private static final String KEY_LIST = "projectors";
    private static final String KEY_CURRENT = "current_projector";
    private static boolean migrated;

    static SharedPreferences prefs(Context c) {
        SharedPreferences p = c.getSharedPreferences(PREFS, Context.MODE_PRIVATE);
        if (!migrated) {
            migrated = true;
            if (p.getAll().isEmpty()) copyOld(c, p);
        }
        return p;
    }

    @SuppressWarnings("unchecked")
    private static void copyOld(Context c, SharedPreferences to) {
        SharedPreferences old = c.getSharedPreferences(OLD_PREFS, Context.MODE_PRIVATE);
        if (old.getAll().isEmpty() || !old.contains(KEY_LIST)) return; // not ours: leave it alone
        SharedPreferences.Editor e = to.edit();
        for (java.util.Map.Entry<String, ?> en : old.getAll().entrySet()) {
            Object v = en.getValue();
            if (v instanceof String) e.putString(en.getKey(), (String) v);
            else if (v instanceof Boolean) e.putBoolean(en.getKey(), (Boolean) v);
            else if (v instanceof Integer) e.putInt(en.getKey(), (Integer) v);
            else if (v instanceof Long) e.putLong(en.getKey(), (Long) v);
            else if (v instanceof Float) e.putFloat(en.getKey(), (Float) v);
            else if (v instanceof java.util.Set) e.putStringSet(en.getKey(), (java.util.Set<String>) v);
        }
        e.apply();
        old.edit().clear().apply();
    }

    static List<Projector> all(Context c) {
        List<Projector> out = new ArrayList<>();
        String raw = prefs(c).getString(KEY_LIST, "");
        for (String line : raw.split("\n")) {
            String[] f = line.split("\t");
            if (f.length < 4) continue;
            try {
                if (isCertified(f[2])) continue; // saved by 0.6-0.8 test builds; never worked
                out.add(new Projector(f[0], f[1], f[2], Integer.parseInt(f[3]), f.length > 4 ? f[4] : ""));
            } catch (NumberFormatException ignored) {}
        }
        return out;
    }

    /** The projector saved for this host id (AUN Care: the serial), or null. */
    static Projector byKey(Context c, String key) {
        if (key == null || key.isEmpty()) return null;
        for (Projector p : all(c)) if (key.equals(p.key)) return p;
        return null;
    }

    static Projector current(Context c) {
        List<Projector> list = all(c);
        String cur = prefs(c).getString(KEY_CURRENT, null);
        for (Projector p : list) if (p.address.equals(cur)) return p;
        return list.isEmpty() ? null : list.get(0);
    }

    static void save(Context c, Projector p) {
        List<Projector> list = all(c);
        for (int i = list.size() - 1; i >= 0; i--) {
            // the same Bluetooth device, or the same projector paired again (its address changed)
            if (list.get(i).address.equals(p.address) || (!p.key.isEmpty() && p.key.equals(list.get(i).key))) list.remove(i);
        }
        list.add(0, p);
        write(c, list);
        prefs(c).edit().putString(KEY_CURRENT, p.address).apply();
    }

    static void setCurrent(Context c, Projector p) {
        prefs(c).edit().putString(KEY_CURRENT, p.address).apply();
    }

    static void forget(Context c, Projector p) {
        List<Projector> list = all(c);
        for (int i = list.size() - 1; i >= 0; i--) {
            if (list.get(i).address.equals(p.address)) list.remove(i);
        }
        write(c, list);
        if (p.address.equals(prefs(c).getString(KEY_CURRENT, null))) {
            prefs(c).edit().remove(KEY_CURRENT).apply();
        }
    }

    private static void write(Context c, List<Projector> list) {
        StringBuilder b = new StringBuilder();
        for (Projector p : list) {
            b.append(p.address).append('\t').append(clean(p.name)).append('\t')
                    .append(clean(p.model)).append('\t').append(p.mode).append('\t')
                    .append(clean(p.key)).append('\n');
        }
        prefs(c).edit().putString(KEY_LIST, b.toString()).apply();
    }

    private static String clean(String s) {
        return s == null ? "" : s.replace('\t', ' ').replace('\n', ' ');
    }
}
