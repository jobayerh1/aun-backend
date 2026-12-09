package bd.com.aunprojector.keyinspector;

import android.app.Activity;
import android.graphics.Typeface;
import android.os.Bundle;
import android.os.Handler;
import android.os.Looper;
import android.view.KeyEvent;
import android.view.WindowManager;
import android.widget.Button;
import android.widget.LinearLayout;
import android.widget.ScrollView;
import android.widget.TextView;
import android.widget.Toast;

/** The whole report on screen (scroll with the D-pad), so it can be photographed if saving fails. */
public class ReportActivity extends Activity {

    private final Handler main = new Handler(Looper.getMainLooper());
    private ScrollView scroll;
    private TextView body;
    private String report;

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);
        getWindow().addFlags(WindowManager.LayoutParams.FLAG_KEEP_SCREEN_ON);
        int p = Ui.dp(this, 24);
        LinearLayout root = new LinearLayout(this);
        root.setOrientation(LinearLayout.VERTICAL);
        root.setBackgroundColor(Ui.BG);
        root.setPadding(p, p, p, p);

        LinearLayout top = new LinearLayout(this);
        top.setOrientation(LinearLayout.HORIZONTAL);
        TextView title = Ui.text(this, "Projector report", 22, Ui.TEXT, true);
        top.addView(title, new LinearLayout.LayoutParams(0, -2, 1));
        Button save = Ui.button(this, "Save report (USB drive or projector)", this::save);
        top.addView(save, new LinearLayout.LayoutParams(-2, -2));
        root.addView(top);
        root.addView(Ui.text(this, "UP / DOWN to scroll, LEFT / RIGHT for a page, BACK to return.", 13, Ui.MUTED, false));

        body = Ui.text(this, "Making the report…", 12, Ui.TEXT, false);
        body.setTypeface(Typeface.MONOSPACE);
        body.setTextIsSelectable(false);
        scroll = new ScrollView(this);
        scroll.setPadding(0, Ui.dp(this, 12), 0, 0);
        scroll.addView(body);
        root.addView(scroll, new LinearLayout.LayoutParams(-1, 0, 1));
        setContentView(root);

        new Thread(() -> {
            String r = Report.build(this);
            main.post(() -> {
                report = r;
                body.setText(r);
            });
        }).start();
    }

    /** D-pad scrolls the report (the Save button keeps focus otherwise). */
    @Override
    public boolean dispatchKeyEvent(KeyEvent e) {
        if (e.getAction() == KeyEvent.ACTION_DOWN) {
            int line = Ui.dp(this, 60), pageStep = scroll.getHeight() - Ui.dp(this, 40);
            switch (e.getKeyCode()) {
                case KeyEvent.KEYCODE_DPAD_DOWN: scroll.smoothScrollBy(0, line); return true;
                case KeyEvent.KEYCODE_DPAD_UP: scroll.smoothScrollBy(0, -line); return true;
                case KeyEvent.KEYCODE_DPAD_RIGHT:
                case KeyEvent.KEYCODE_PAGE_DOWN: scroll.smoothScrollBy(0, pageStep); return true;
                case KeyEvent.KEYCODE_DPAD_LEFT:
                case KeyEvent.KEYCODE_PAGE_UP: scroll.smoothScrollBy(0, -pageStep); return true;
                default: break;
            }
        }
        return super.dispatchKeyEvent(e);
    }

    private void save() {
        if (report == null) {
            Toast.makeText(this, "Still making the report…", Toast.LENGTH_SHORT).show();
            return;
        }
        Exporter.choose(this, report);
    }

    @Override
    protected void onActivityResult(int requestCode, int resultCode, android.content.Intent data) {
        super.onActivityResult(requestCode, resultCode, data);
        Exporter.onResult(this, requestCode, resultCode, data);
    }
}
