package bd.com.aunprojector.remote;

import android.annotation.SuppressLint;
import android.content.Context;
import android.graphics.Canvas;
import android.graphics.Paint;
import android.graphics.Path;
import android.graphics.RectF;
import android.util.AttributeSet;
import android.view.HapticFeedbackConstants;
import android.view.MotionEvent;
import android.view.View;

/**
 * Round direction pad: four press zones around a blue OK button.
 * The zone pressed lights up and its arrow turns white while the finger is down;
 * key down is sent on touch and key up on release, so holding repeats like a real remote.
 */
@android.annotation.TargetApi(26)
public class DpadView extends View {

    public static final int NONE = -1, UP = 0, RIGHT = 1, DOWN = 2, LEFT = 3, CENTER = 4;

    public interface Listener {
        void onDown(int zone);
        void onUp(int zone);
    }

    private final float dp;
    private final Paint base = new Paint(Paint.ANTI_ALIAS_FLAG);
    private final Paint pressedFill = new Paint(Paint.ANTI_ALIAS_FLAG);
    private final Paint seam = new Paint(Paint.ANTI_ALIAS_FLAG);
    private final Paint chevron = new Paint(Paint.ANTI_ALIAS_FLAG);
    private final Paint okFill = new Paint(Paint.ANTI_ALIAS_FLAG);
    private final Paint ring = new Paint(Paint.ANTI_ALIAS_FLAG);
    // Theme colours (values/ = light, values-night/ = dark): AUN Care's own palette.
    private final int cIcon, cAccent, cOk, cOkPressed;
    private final RectF outer = new RectF(), inner = new RectF();
    private final Path wedge = new Path(), arrow = new Path();

    private Listener listener;
    private int pressed = NONE;

    public DpadView(Context c) { this(c, null); }

    public DpadView(Context c, AttributeSet a) {
        super(c, a);
        dp = getResources().getDisplayMetrics().density;
        base.setColor(c.getColor(R.color.remote_surface));
        pressedFill.setColor(c.getColor(R.color.remote_surface2));
        seam.setStrokeWidth(dp);
        seam.setColor(c.getColor(R.color.remote_stroke));
        // The thin border every AUN Care card has, so the pad reads as one of them.
        ring.setStyle(Paint.Style.STROKE);
        ring.setStrokeWidth(dp);
        ring.setColor(c.getColor(R.color.remote_stroke));
        cIcon = c.getColor(R.color.remote_icon);
        cAccent = c.getColor(R.color.remote_accent);
        cOk = c.getColor(R.color.remote_light);
        cOkPressed = c.getColor(R.color.remote_accent);
        chevron.setStyle(Paint.Style.STROKE);
        chevron.setStrokeWidth(2.6f * dp);
        chevron.setStrokeCap(Paint.Cap.ROUND);
        chevron.setStrokeJoin(Paint.Join.ROUND);
        setContentDescription(Texts.t("Direction pad. The middle is OK."));
    }

    public void setListener(Listener l) { listener = l; }

    /** As big as the space allows (a square), like the Google TV remote's pad. */
    @Override
    protected void onMeasure(int widthSpec, int heightSpec) {
        int w = MeasureSpec.getSize(widthSpec), h = MeasureSpec.getSize(heightSpec);
        int size = MeasureSpec.getMode(heightSpec) == MeasureSpec.UNSPECIFIED ? w : Math.min(w, h);
        size = Math.min(size, (int) (420 * dp));
        setMeasuredDimension(size, size);
    }

    private float radius() { return Math.min(getWidth(), getHeight()) / 2f - dp; }

    private float okRadius() { return radius() * 0.44f; }

    @Override
    protected void onDraw(Canvas canvas) {
        float cx = getWidth() / 2f, cy = getHeight() / 2f, R = radius(), r = okRadius();

        canvas.drawCircle(cx, cy, R, base);
        canvas.drawCircle(cx, cy, R - dp / 2f, ring);

        if (pressed >= UP && pressed <= LEFT) {
            float start = new float[]{225, 315, 45, 135}[pressed];
            outer.set(cx - R, cy - R, cx + R, cy + R);
            inner.set(cx - r, cy - r, cx + r, cy + r);
            wedge.reset();
            wedge.arcTo(outer, start, 90, true);
            wedge.arcTo(inner, start + 90, -90);
            wedge.close();
            canvas.drawPath(wedge, pressedFill);
        }

        // Barely-there diagonal seams between the four zones.
        for (int i = 0; i < 4; i++) {
            double a = Math.toRadians(45 + 90 * i);
            float c = (float) Math.cos(a), s = (float) Math.sin(a);
            canvas.drawLine(cx + c * (r + 8 * dp), cy + s * (r + 8 * dp),
                    cx + c * (R - 12 * dp), cy + s * (R - 12 * dp), seam);
        }

        // Arrows: one chevron drawn pointing up, rotated into each zone.
        float d = (R + r) / 2f + 2 * dp, w = 11 * dp, h = 6 * dp;
        for (int i = 0; i < 4; i++) {
            chevron.setColor(pressed == i ? cAccent : cIcon);
            canvas.save();
            canvas.rotate(90 * i, cx, cy);
            arrow.reset();
            arrow.moveTo(cx - w, cy - d + h);
            arrow.lineTo(cx, cy - d - h);
            arrow.lineTo(cx + w, cy - d + h);
            canvas.drawPath(arrow, chevron);
            canvas.restore();
        }

        // OK: AUN Care's tonal blue disc that turns solid blue while pressed.
        okFill.setColor(pressed == CENTER ? cOkPressed : cOk);
        canvas.drawCircle(cx, cy, pressed == CENTER ? r - 3 * dp : r, okFill);
    }

    @SuppressLint("ClickableViewAccessibility")
    @Override
    public boolean onTouchEvent(MotionEvent e) {
        switch (e.getActionMasked()) {
            case MotionEvent.ACTION_DOWN: {
                int zone = hit(e.getX(), e.getY());
                if (zone == NONE) return false;
                getParent().requestDisallowInterceptTouchEvent(true);
                pressed = zone;
                performHapticFeedback(HapticFeedbackConstants.VIRTUAL_KEY);
                if (listener != null) listener.onDown(zone);
                invalidate();
                return true;
            }
            case MotionEvent.ACTION_UP:
            case MotionEvent.ACTION_CANCEL:
                if (pressed != NONE) {
                    int zone = pressed;
                    pressed = NONE;
                    if (listener != null) listener.onUp(zone);
                    invalidate();
                }
                return true;
            default:
                return true;
        }
    }

    private int hit(float x, float y) {
        float dx = x - getWidth() / 2f, dy = y - getHeight() / 2f;
        double dist = Math.hypot(dx, dy);
        if (dist > radius()) return NONE;
        if (dist <= okRadius() + 4 * dp) return CENTER;
        double angle = Math.toDegrees(Math.atan2(dy, dx)); // right = 0, down = 90, up = -90
        if (angle >= -135 && angle < -45) return UP;
        if (angle >= -45 && angle < 45) return RIGHT;
        if (angle >= 45 && angle < 135) return DOWN;
        return LEFT;
    }
}
