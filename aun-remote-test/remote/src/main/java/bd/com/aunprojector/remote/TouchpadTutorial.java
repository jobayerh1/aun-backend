package bd.com.aunprojector.remote;

import android.annotation.SuppressLint;
import android.content.Context;
import android.graphics.Canvas;
import android.graphics.Paint;
import android.graphics.Path;
import android.graphics.RectF;
import android.graphics.Typeface;
import android.os.SystemClock;
import android.view.Gravity;
import android.view.View;
import android.widget.LinearLayout;
import android.widget.TextView;

/**
 * First-time touchpad lesson, shown over the touchpad: a little TV screen above a little
 * touchpad, with a finger acting out each gesture and the pointer answering on the screen.
 * Four steps: move, click, scroll, drag. "Next" walks through them; "Skip" or the last
 * "Got it" closes it.
 */
@SuppressLint("ViewConstructor")
@android.annotation.TargetApi(26)
final class TouchpadTutorial extends LinearLayout {

    interface Done { void onDone(); }

    private static final String[][] STEPS = {
            {"Slide one finger to move the pointer",
                    "Use the touchpad in Netflix, Prime Video and other apps the arrows can't move in."},
            {"Tap to click", "Tap anywhere on the touchpad. The pointer clicks where it is."},
            {"Slide two fingers to scroll", "Up and down, like scrolling a page on your phone."},
            {"Tap, then touch again and hold to drag",
                    "Slide to move a video's seek bar. Lift your finger to let go."},
    };

    private final float dp;
    private final Demo demo;
    private final TextView title, sub, dots, next;
    private int step;

    TouchpadTutorial(Context c, Done done) {
        super(c);
        dp = c.getResources().getDisplayMetrics().density;
        setOrientation(VERTICAL);
        setBackgroundResource(R.drawable.remote_bg_pad);
        setPadding(px(20), px(20), px(20), px(16));
        setClickable(true); // the lesson sits on top of the real touchpad

        demo = new Demo(c);
        addView(demo, new LayoutParams(LayoutParams.MATCH_PARENT, 0, 1f));

        title = text(18, R.color.remote_text, true);
        addView(title, lp(12));
        sub = text(14, R.color.remote_muted, false);
        sub.setLineSpacing(0, 1.15f);
        addView(sub, lp(4));
        dots = text(12, R.color.remote_muted, false);
        dots.setLetterSpacing(0.3f);
        addView(dots, lp(10));

        LinearLayout buttons = new LinearLayout(c);
        buttons.setGravity(Gravity.CENTER_VERTICAL);
        TextView skip = text(15, R.color.remote_muted, true);
        skip.setText(Texts.t("Skip"));
        skip.setPadding(px(16), px(12), px(16), px(12));
        skip.setBackgroundResource(R.drawable.remote_bg_row);
        skip.setOnClickListener(v -> done.onDone());
        buttons.addView(skip);
        buttons.addView(new View(c), new LayoutParams(0, 1, 1f));
        next = text(15, R.color.remote_on_accent, true);
        next.setMinWidth(px(120));
        next.setPadding(px(20), px(12), px(20), px(12));
        next.setBackgroundResource(R.drawable.remote_bg_button);
        next.setOnClickListener(v -> {
            if (step == STEPS.length - 1) done.onDone();
            else show(step + 1);
        });
        buttons.addView(next);
        addView(buttons, lp(12));

        show(0);
    }

    private void show(int s) {
        step = s;
        title.setText(Texts.t(STEPS[s][0]));
        sub.setText(Texts.t(STEPS[s][1]));
        StringBuilder d = new StringBuilder();
        for (int i = 0; i < STEPS.length; i++) d.append(i == s ? '●' : '○');
        dots.setText(d);
        next.setText(Texts.t(s == STEPS.length - 1 ? "Got it" : "Next"));
        demo.restart();
    }

    private int px(float v) { return (int) (v * dp + 0.5f); }

    private LayoutParams lp(int top) {
        LayoutParams l = new LayoutParams(LayoutParams.MATCH_PARENT, LayoutParams.WRAP_CONTENT);
        l.topMargin = px(top);
        return l;
    }

    private TextView text(float sp, int color, boolean medium) {
        TextView t = new TextView(getContext());
        t.setTextSize(sp);
        t.setTextColor(getContext().getColor(color));
        t.setGravity(Gravity.CENTER);
        t.setTypeface(medium ? Fonts.semibold(getContext()) : Fonts.regular(getContext()));
        return t;
    }

    // ------------------------------------------------------------------ the animation

    private final class Demo extends View {
        private static final long LOOP = 2800;
        private final Paint screenFill = new Paint(Paint.ANTI_ALIAS_FLAG);
        private final Paint frame = new Paint(Paint.ANTI_ALIAS_FLAG);
        private final Paint padFill = new Paint(Paint.ANTI_ALIAS_FLAG);
        private final Paint fill = new Paint(Paint.ANTI_ALIAS_FLAG);
        private final Paint ring = new Paint(Paint.ANTI_ALIAS_FLAG);
        private final Paint pointerOutline = new Paint(Paint.ANTI_ALIAS_FLAG);
        private final RectF screen = new RectF(), pad = new RectF(), tmp = new RectF();
        private final Path arrow = new Path();
        private long start;
        /** The finger: dark on the light theme, light on the dark one (white vanished on light). */
        private final int fingerColor, accent;

        Demo(Context c) {
            super(c);
            screenFill.setColor(0xFF0B0C0E);
            frame.setStyle(Paint.Style.STROKE);
            frame.setStrokeWidth(2 * dp);
            frame.setColor(c.getColor(R.color.remote_off));
            padFill.setColor(c.getColor(R.color.remote_surface2));
            fingerColor = c.getColor(R.color.remote_text) & 0x00FFFFFF;
            accent = 0x0188FE; // AUN blue, as on the projector screen
            ring.setStyle(Paint.Style.STROKE);
            pointerOutline.setStyle(Paint.Style.STROKE);
            pointerOutline.setStrokeWidth(1.2f * dp);
            pointerOutline.setColor(0xFF101214);
            pointerOutline.setStrokeJoin(Paint.Join.ROUND);
            // Classic mouse pointer, tip at (0,0), 16dp tall.
            float u = dp;
            arrow.moveTo(0, 0);
            arrow.lineTo(0, 16 * u);
            arrow.lineTo(4.2f * u, 12f * u);
            arrow.lineTo(7f * u, 18f * u);
            arrow.lineTo(9.6f * u, 16.9f * u);
            arrow.lineTo(6.9f * u, 11.1f * u);
            arrow.lineTo(12.4f * u, 11f * u);
            arrow.close();
        }

        void restart() {
            start = SystemClock.uptimeMillis();
            invalidate();
        }

        @Override
        protected void onDraw(Canvas c) {
            float w = getWidth(), h = getHeight();
            if (w <= 0 || h <= 0) return;
            float t = ((SystemClock.uptimeMillis() - start) % LOOP) / (float) LOOP;

            // Layout: TV screen on top, touchpad underneath.
            float sh = h * 0.40f, sw = Math.min(w * 0.82f, sh * 16f / 9f);
            sh = sw * 9f / 16f;
            float ph = h * 0.46f, pw = Math.min(w * 0.6f, ph * 1.35f);
            float gap = Math.max(10 * dp, (h - sh - ph) / 2f);
            float top = (h - sh - gap - ph) / 2f;
            screen.set((w - sw) / 2f, top, (w + sw) / 2f, top + sh);
            pad.set((w - pw) / 2f, screen.bottom + gap, (w + pw) / 2f, screen.bottom + gap + ph);

            c.drawRoundRect(screen, 8 * dp, 8 * dp, screenFill);
            c.drawRoundRect(screen, 8 * dp, 8 * dp, frame);
            c.drawRoundRect(pad, 18 * dp, 18 * dp, padFill);
            c.drawRoundRect(pad, 18 * dp, 18 * dp, frame);

            switch (step) {
                case 0: drawMove(c, t); break;
                case 1: drawTap(c, t); break;
                case 2: drawScroll(c, t); break;
                default: drawDrag(c, t); break;
            }
            postInvalidateOnAnimation();
        }

        // Normalised position (-1..1) to a point in the screen / on the pad.
        private float sx(float u) { return screen.centerX() + u * screen.width() * 0.38f; }
        private float sy(float v) { return screen.centerY() + v * screen.height() * 0.36f; }
        private float px_(float u) { return pad.centerX() + u * pad.width() * 0.34f; }
        private float py_(float v) { return pad.centerY() + v * pad.height() * 0.34f; }

        private void drawMove(Canvas c, float t) {
            double a = 2 * Math.PI * t;
            float u = (float) Math.sin(a) * 0.85f, v = (float) Math.sin(2 * a) * 0.5f;
            finger(c, px_(u), py_(v), true, false, 1f);
            pointer(c, sx(u), sy(v));
        }

        private void drawTap(Canvas c, float t) {
            // A button on the screen; the pointer rests on it and it lights up on the tap.
            boolean hit = t > 0.40f && t < 0.62f;
            fill.setColor(hit ? 0xFF0188FE : 0xFF2A2F36);
            float bw = screen.width() * 0.34f, bh = screen.height() * 0.24f;
            tmp.set(screen.centerX() - bw / 2, screen.centerY() - bh / 2, screen.centerX() + bw / 2, screen.centerY() + bh / 2);
            c.drawRoundRect(tmp, bh / 2, bh / 2, fill);
            pointer(c, screen.centerX() + bw * 0.12f, screen.centerY() + bh * 0.05f);

            float fx = pad.centerX(), fy = pad.centerY();
            if (t > 0.18f && t < 0.78f) {
                boolean down = t > 0.36f && t < 0.46f;
                finger(c, fx, fy, down, false, fade(t, 0.18f, 0.78f));
            }
            ripple(c, fx, fy, t, 0.40f, 0.80f);
        }

        private void drawScroll(Canvas c, float t) {
            float p = clamp((t - 0.15f) / 0.6f);
            p = p * p * (3 - 2 * p); // ease
            // Page content that moves up as the fingers move up.
            c.save();
            c.clipRect(screen.left + 2 * dp, screen.top + 2 * dp, screen.right - 2 * dp, screen.bottom - 2 * dp);
            float rowGap = screen.height() * 0.22f, off = p * rowGap * 2.5f;
            fill.setColor(0xFF2A2F36);
            for (int i = 0; i < 9; i++) {
                float y = screen.top + rowGap * 0.6f + i * rowGap - off;
                float lw = screen.width() * (i % 3 == 0 ? 0.62f : 0.48f);
                tmp.set(screen.left + screen.width() * 0.1f, y, screen.left + screen.width() * 0.1f + lw, y + rowGap * 0.42f);
                c.drawRoundRect(tmp, 3 * dp, 3 * dp, fill);
            }
            c.restore();
            if (t > 0.08f && t < 0.86f) {
                float v = 0.6f - 1.2f * p, a = fade(t, 0.08f, 0.86f);
                finger(c, px_(-0.28f), py_(v), true, false, a);
                finger(c, px_(0.28f), py_(v), true, false, a);
            }
        }

        private void drawDrag(Canvas c, float t) {
            // Seek bar on the screen; the knob follows the pointer while the button is held.
            float slide = clamp((t - 0.34f) / 0.42f);
            slide = slide * slide * (3 - 2 * slide);
            float u = -0.55f + 1.1f * slide;
            float barY = sy(0.55f);
            fill.setColor(0xFF3A4048);
            c.drawRect(sx(-0.95f), barY - 1.5f * dp, sx(0.95f), barY + 1.5f * dp, fill);
            fill.setColor(0xFF0188FE);
            c.drawRect(sx(-0.95f), barY - 1.5f * dp, sx(u), barY + 1.5f * dp, fill);
            c.drawCircle(sx(u), barY, 5 * dp, fill);
            pointer(c, sx(u), barY);

            float fx = px_(u), fy = py_(0.25f);
            if (t > 0.04f && t < 0.88f) {
                boolean tap = t > 0.12f && t < 0.19f;
                boolean hold = t > 0.27f && t < 0.80f;
                finger(c, fx, fy, tap || hold, hold, fade(t, 0.04f, 0.88f));
            }
            ripple(c, px_(-0.55f), fy, t, 0.14f, 0.40f);
        }

        /** Touching: solid dot with a soft halo (blue while holding for a drag). Hovering: thin ring. */
        private void finger(Canvas c, float x, float y, boolean down, boolean holding, float alpha) {
            int a = (int) (255 * alpha);
            if (down) {
                fill.setColor(holding ? accent : fingerColor);
                fill.setAlpha((int) (a * (holding ? 0.45f : 0.22f)));
                c.drawCircle(x, y, 21 * dp, fill);
                fill.setColor(fingerColor);
                fill.setAlpha((int) (a * 0.92f));
                c.drawCircle(x, y, 11 * dp, fill);
            } else {
                ring.setColor(fingerColor);
                ring.setAlpha((int) (a * 0.45f));
                ring.setStrokeWidth(2 * dp);
                c.drawCircle(x, y, 13 * dp, ring);
            }
            fill.setAlpha(255);
        }

        private void ripple(Canvas c, float x, float y, float t, float from, float to) {
            if (t < from || t > to) return;
            float p = (t - from) / (to - from);
            ring.setColor(fingerColor);
            ring.setAlpha((int) (160 * (1 - p)));
            ring.setStrokeWidth(2 * dp);
            c.drawCircle(x, y, (11 + 22 * p) * dp, ring);
        }

        private void pointer(Canvas c, float x, float y) {
            c.save();
            c.translate(x, y);
            fill.setColor(0xFFFFFFFF);
            c.drawPath(arrow, fill);
            c.drawPath(arrow, pointerOutline);
            c.restore();
        }

        private float fade(float t, float from, float to) {
            float in = clamp((t - from) / 0.06f), out = clamp((to - t) / 0.06f);
            return Math.min(in, out);
        }

        private float clamp(float v) { return Math.max(0f, Math.min(1f, v)); }
    }
}
