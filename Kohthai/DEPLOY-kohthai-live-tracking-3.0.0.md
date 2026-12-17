# Kohthai Live Tracking 3.0.0: deploy notes

**File to upload:** `Kohthai/kohthai-live-tracking.zip` (v3.0.0)
**Your original 2.9.8, kept for rollback:** `Kohthai/kohthai-live-tracking-2.9.8-original.zip`

The /track-order/ page itself needs **no edit**: the shortcode `[kohthai_live_tracking]` is the same.

## Install (5 minutes)

1. WordPress → **Plugins → Add New → Upload Plugin** → choose `kohthai-live-tracking.zip` → **Install Now**.
2. WordPress says the plugin is already installed. Click **Replace current with uploaded**.
   (This exact upgrade, 2.9.8 → 3.0.0, was run on the test site and succeeded.)
3. **WP Rocket → Clear and preload cache.** The old page is cached with the old form.
4. If Cloudflare caches HTML for the site: **Caching → Purge → Custom purge** → `https://kohthaibd.com/track-order/`.
5. Open `https://kohthaibd.com/track-order/` on your phone and search a recent order number, then a phone number.

The plugin creates its own table (`wp_kohthai_trk_events`) by itself on the first page load. No settings page:
the Pathao login and webhook secret come from the official Pathao plugin, as before.

## To get "Live from Pathao" (instant, dated steps)

Every step Pathao reports is saved the moment Pathao sends it, but only if Pathao's **webhook** reaches the
site. Both addresses exist on kohthaibd.com today (checked 17 Dec 2026), and the plugin listens on both:

- `https://kohthaibd.com/wp-json/ptc/v1/webhook` (official Pathao plugin)
- `https://kohthaibd.com/wp-json/slb-ste/v1/pathao` (Send to ERP)

In the Pathao merchant panel (Developer / Webhook), check that one of them is set, without `www`.
If Cloudflare's WAF or Bot Fight Mode is on, it must not challenge POSTs to `/wp-json/`.

**How you will know it works:** after the next parcel moves, its tracking page shows a green dot and
**LIVE FROM PATHAO**. Until then the page still works exactly as before, by asking Pathao's API
(shown as "PATHAO TRACKING").

## What changes for customers

- New look in Kohthai's own design: a chocolate band with gold steps and a Playfair headline, and
  cream cards. Every step has its own date. Failed attempts, holds and returns are shown with Pathao's
  reason and what to do.
- Searching by phone shows the customer's **newest** order. 2.9.8 showed the newest order that had a
  tracking number, often an old delivered one. Their other orders are buttons underneath.
- Privacy: the name shows as "Sadia R." (2.9.8 showed the full name to anyone who typed an order number).
- New link format for SMS / WhatsApp: `https://kohthaibd.com/track-order/?order=1234` opens the page and searches straight away.

## Two faults of the live 2.9.8 page that 3.0.0 fixes

1. **WP Rocket delays its script** (and jQuery), so "Track Order" does nothing until the visitor has
   tapped or scrolled the page somewhere. Seen on the live page: `type="text/rocketlazyloadscript"`.
2. **Hard nonce check**: once the cached page is older than the security token (~12–24 h), **every**
   search fails with "Connection error" until the cache is cleared. 3.0.0 fetches a fresh token and retries.

Also fixed: "Delivery failed" read as "Cancelled"; a parcel booked but not yet picked up showed no tracking;
another courier's number was sent to Pathao; only the first of several parcels was shown; every customer
behind Cloudflare shared one search limit; Pathao's raw error text was shown; Font Awesome icons
(now inline SVG); the leftover AUN-blue icon.

## Optional, your call (page content, not the plugin)

The section above the tracker on /track-order/ is pink (`#fff4f7`) with a red search icon (`#e22357`),
which is not the site palette. Cream `#faf7f3` and chocolate `#654321` would match the tracker and the
rest of the site. Edit it in the Flatsome page builder if you agree. I have not touched it.

The small "Track Your Order" heading inside the old box is gone, because the page already has its own
"Order Tracking" title.

## Rollback

Same steps with `kohthai-live-tracking-2.9.8-original.zip` → **Replace current with uploaded**, then clear WP Rocket.

## Tests

`Kohthai/test-kohthai-live-tracking.php`: **118 passed, 0 failed** on the bench, against the real official
Pathao plugin 2.1.2 (webhook signatures, repeats/floods, times, every state, API fallback + token reuse,
phone/order search, privacy, Cloudflare IP, WP Rocket guards, dead-nonce retry, rate limit).
Preview screenshots (the live page in a local browser, new tracker swapped in):
`Kohthai/kohthai-live-tracking-preview/`.
