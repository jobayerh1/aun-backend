package bd.com.aunprojector.keyinspector;

import android.content.ContentValues;
import android.content.Context;
import android.graphics.Color;
import android.graphics.drawable.GradientDrawable;
import android.graphics.drawable.StateListDrawable;
import android.net.Uri;
import android.os.Build;
import android.os.Environment;
import android.provider.MediaStore;
import android.util.TypedValue;
import android.view.Gravity;
import android.widget.Button;
import android.widget.TextView;

import java.io.File;
import java.io.FileOutputStream;
import java.io.OutputStream;
import java.nio.charset.StandardCharsets;
import java.text.SimpleDateFormat;
import java.util.Date;
import java.util.Locale;

/** Shared look (big, D-pad friendly, clear focus ring) and saving the report. */
final class Ui {

    static final int BG = 0xFF101214, SURFACE = 0xFF1D2024, TEXT = 0xFFE8EAED, MUTED = 0xFF8E959D,
            ACCENT = 0xFF0188FE, OK = 0xFF34C759, WARN = 0xFFFFB020;

    private Ui() {}

    static int dp(Context c, float v) {
        return Math.round(TypedValue.applyDimension(TypedValue.COMPLEX_UNIT_DIP, v, c.getResources().getDisplayMetrics()));
    }

    static TextView text(Context c, String s, float sp, int color, boolean bold) {
        TextView t = new TextView(c);
        t.setText(s);
        t.setTextSize(sp);
        t.setTextColor(color);
        if (bold) t.setTypeface(t.getTypeface(), android.graphics.Typeface.BOLD);
        return t;
    }

    /** A button that shows a thick blue ring when the remote's D-pad is on it. */
    static Button button(Context c, String s, Runnable onClick) {
        Button b = new Button(c);
        b.setText(s);
        b.setAllCaps(false);
        b.setTextSize(16);
        b.setTextColor(TEXT);
        b.setGravity(Gravity.CENTER_VERTICAL | Gravity.START);
        b.setPadding(dp(c, 16), dp(c, 10), dp(c, 16), dp(c, 10));
        b.setStateListAnimator(null);
        StateListDrawable bg = new StateListDrawable();
        bg.addState(new int[]{android.R.attr.state_focused}, box(c, 0xFF203A55, ACCENT, 3));
        bg.addState(new int[]{android.R.attr.state_pressed}, box(c, 0xFF203A55, ACCENT, 3));
        bg.addState(new int[]{}, box(c, SURFACE, SURFACE, 3));
        b.setBackground(bg);
        b.setFocusable(true);
        b.setOnClickListener(v -> onClick.run());
        return b;
    }

    static GradientDrawable box(Context c, int fill, int stroke, int strokeDp) {
        GradientDrawable g = new GradientDrawable();
        g.setColor(fill);
        g.setCornerRadius(dp(c, 12));
        g.setStroke(dp(c, strokeDp), stroke);
        return g;
    }

    /** Saves text to the projector's Download folder. Returns where, or throws. */
    static String save(Context c, String text) throws Exception {
        String name = "AUN-key-report-" + new SimpleDateFormat("yyyyMMdd-HHmmss", Locale.US).format(new Date()) + ".txt";
        byte[] bytes = text.getBytes(StandardCharsets.UTF_8);
        if (Build.VERSION.SDK_INT >= 29) {
            ContentValues v = new ContentValues();
            v.put(MediaStore.MediaColumns.DISPLAY_NAME, name);
            v.put(MediaStore.MediaColumns.MIME_TYPE, "text/plain");
            v.put(MediaStore.MediaColumns.RELATIVE_PATH, Environment.DIRECTORY_DOWNLOADS);
            Uri uri = c.getContentResolver().insert(MediaStore.Downloads.EXTERNAL_CONTENT_URI, v);
            if (uri == null) throw new IllegalStateException("Downloads folder not available");
            try (OutputStream o = c.getContentResolver().openOutputStream(uri)) {
                if (o == null) throw new IllegalStateException("can't write");
                o.write(bytes);
            }
        } else {
            File dir = Environment.getExternalStoragePublicDirectory(Environment.DIRECTORY_DOWNLOADS);
            //noinspection ResultOfMethodCallIgnored
            dir.mkdirs();
            try (FileOutputStream o = new FileOutputStream(new File(dir, name))) {
                o.write(bytes);
            }
        }
        return "Download/" + name;
    }

    static int dim(int color) { return Color.argb(160, Color.red(color), Color.green(color), Color.blue(color)); }
}
