# Breo 11.11 on the website (11–13 Nov 2026)

10% off all four products, no code, as a WooCommerce scheduled sale price. Social posts link to
`breo.bd/shop/` and `breo.bd`, so the shop page is the sale page (no separate landing page).

## WooCommerce (done by the owner, prices verified live on 28 Oct)
Each product → General → Sale price + Schedule: **From 2026-11-11, To 2026-11-13**
(WooCommerce ends the sale at 23:59:59 on the 13th, in the site's time, UTC+6).
N6 mini 8,290 → **7,461** · P2 6,850 → **6,165** · No.7 5,950 → **5,355** · See KE 4,750 → **4,275**

## Breo Campaign Bar 1.0.1 (Settings → Breo Campaign Bar)
- Run the campaign: on
- Bar message:
  `<strong>11.11 sale</strong>: 10% off every Breo massager, no code needed. Only {countdown} left. <a href="/shop/">Shop the sale</a>`
- Product page note: `<strong>11.11</strong>: 10% off every Breo massager, no code needed.`
- Timezone Asia/Dhaka · Starts **11/11/2026 12:00 AM** · Ends **14/11/2026 12:00 AM**
- Let visitors close it: on, **1** day
- Sale notices: on (defaults). On each product page the bar says "Sale on now · save ৳829 on this massager"
  and the note "On sale: you save ৳829. Ends on 13 Nov 2026"; the cards get "Save ৳829 / ৳685 / ৳595 / ৳475".
- When both are running: Show the campaign
- Popup banner: on · Main image `popup-main.webp` · Phone image `popup-phone.webp` · Tapping it opens `/shop/`
  · Coupon code: empty · Button "Shop the 11.11 sale" · Countdown on · after 6 s / 40% / leaving · first page
  · keep away **1** day · phones and computers · width 560
- Save, then "Preview on the site".

1.0.1 applies the scheduled prices at the campaign's start and end before clearing the cache, so prices and
pages switch together. Still check the shop page on the morning of 11 Nov and 14 Nov.

## Files
`popup.html` (source, same look as posts/nov/b05) · `render.py` · `popup-main.{jpg,webp}` 1080×1080 ·
`popup-phone.{jpg,webp}` 1080×1350 · `assets/` trimmed product cutouts.
