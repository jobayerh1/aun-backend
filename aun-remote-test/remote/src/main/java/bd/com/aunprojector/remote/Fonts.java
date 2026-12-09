package bd.com.aunprojector.remote;

import android.content.Context;
import android.graphics.Typeface;
import android.view.View;
import android.view.ViewGroup;
import android.widget.TextView;

/**
 * AUN Care's one typeface, Hind Siliguri (Bengali + Latin), so the remote reads like the rest of
 * the app in both languages.
 *
 * The module ships no font of its own: inside AUN Care it borrows the app's bundled files, which
 * Flutter packs into the APK under flutter_assets/. In the standalone test app they are not there
 * and the system font is used (Android draws Bangla with its own Noto Bengali).
 */
final class Fonts {

    private static final String DIR = "flutter_assets/assets/fonts/HindSiliguri-";
    private static Typeface regular, medium, semibold;
    private static boolean loaded;

    private static void load(Context c) {
        if (loaded) return;
        loaded = true;
        regular = from(c, "Regular", Typeface.create("sans-serif", Typeface.NORMAL));
        medium = from(c, "Medium", Typeface.create("sans-serif-medium", Typeface.NORMAL));
        semibold = from(c, "SemiBold", medium);
    }

    private static Typeface from(Context c, String weight, Typeface fallback) {
        try {
            return Typeface.createFromAsset(c.getApplicationContext().getAssets(), DIR + weight + ".ttf");
        } catch (RuntimeException e) {
            return fallback; // not inside AUN Care
        }
    }

    static Typeface regular(Context c) { load(c); return regular; }
    static Typeface medium(Context c) { load(c); return medium; }
    static Typeface semibold(Context c) { load(c); return semibold; }

    /** Puts the app font on every text in a view tree: medium where the layout asked for medium. */
    static void applyAll(View v) {
        if (v instanceof TextView) {
            TextView t = (TextView) v;
            Typeface was = t.getTypeface();
            boolean heavy = was != null && (was.isBold() || "medium".equals(v.getTag()));
            t.setTypeface(heavy ? semibold(v.getContext()) : regular(v.getContext()));
        }
        if (v instanceof ViewGroup) {
            ViewGroup g = (ViewGroup) v;
            for (int i = 0; i < g.getChildCount(); i++) applyAll(g.getChildAt(i));
        }
    }
}
