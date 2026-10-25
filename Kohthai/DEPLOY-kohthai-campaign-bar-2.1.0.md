# Deploy — Kohthai Campaign Notice Bar v2.1.0

**File:** `Kohthai\kohthai-campaign-bar.zip` · 2.0.0 → **2.1.0**
**Tests (wp-local bench):** main harness **170 passed / 0 failed** (was 159) · new popup harness **87 passed / 0 failed** · PHP 8.2 lint clean.

Kohthai was built on AUN's **1.8.3** engine. AUN is now on **1.10.0**, so Kohthai was missing two
releases. Both are now merged in.

---

## What you get

### 1. Campaign popup banner (from AUN 1.10.0)

**Settings → Kohthai Campaign Bar → Campaign Popup Banner.** It is **off until you switch it on.**

It replaces the Flatsome lightbox code that had to be pasted in and removed by hand for every
campaign. It uses the campaign's own on/off switch and start/end time, so there is nothing extra
to schedule.

- **When it opens:** after N seconds, or once the visitor has scrolled X% down the page, or when
  the mouse heads for the browser tabs to leave (computers only), whichever comes first.
- **When it waits:** never while someone is typing in a form, over another open window (cart
  drawer, image zoom, Google sign-in), in a background tab, or before the image has fully loaded.
- **How often:** at most once per visit, and N quiet days after someone closes it. Once someone
  taps it, copies the code or places an order, it never shows again for that campaign.
- **Where it never shows:** cart, checkout, My Account and order pages, or the page it links to.
- **Features:** a one-tap **Copy** button for the coupon, a live countdown to the campaign end, a
  separate phone image, and on phones a bottom sheet you can swipe away.
- **Admin:** a **Preview on the site** button (only you see it), and shown / tapped / copied /
  closed counts for each campaign.

### 2. The campaign now outranks the automatic sale message (from AUN 1.9.0)

> ⚠️ **This is a behaviour change.**

Before, if **any** bag had a WooCommerce sale with an end date, the automatic "Flash Sale Active!"
message replaced your scheduled campaign on **every page except that bag's own page**. So one
discounted bag silently killed a campaign you had deliberately scheduled.

Now your campaign wins by default. A new setting, **"When both are running"**, lets you switch
back to the old order. A bag on sale still always shows its own sale notice on its own page.

Also: an empty message box no longer blanks the bar when the other message has something to say.

### 3. WP Rocket fix for the top bar (from AUN 1.10.0)

WP Rocket's "Delay JavaScript execution" was holding back the top bar's own script until the
visitor's first tap or scroll. Until then the countdown stood still, a notice the visitor had
closed came back, and a scheduled notice stayed hidden.

---

## Kohthai-specific, kept and added

- **Unchanged:** the shortcodes `[kohthai_campaign_notice]` / `[kohthai_campaign_product_notice]`,
  your saved settings (same option key), bag wording, the brown palette, and the
  `.kohthai-smart-sale-bubble` CSS class your theme may target.
- **The new popup is in Kohthai's colours, not AUN's blue:**
  - **Chocolate #654321:** the Copy button, the countdown digits and the focus ring.
  - **Tan dashed border** around the coupon box.
  - **Warm backdrop** instead of AUN's navy.
- **The main button is a chocolate gradient** that ends on a slightly lighter chocolate, **not the
  tan**. White text on the tan (#a08565) is only 3.48:1 contrast, which fails readability at that
  size. The lighter chocolate is 6.5:1.
- **Kept green on purpose:** the **"Copied ✓"** state, in the same green as your in-stock line,
  because it means "done".
- **Kept red on purpose:** the pulsing dot beside the countdown, because it signals urgency.
- **No Bangla fields:** the popup's Bangla image and Bangla button-text fields are **hidden**, like
  the rest of the plugin's Bangla fields, because Kohthai has no TranslatePress.
- **Kohthai examples:** the placeholders show `/shop/` and `/returns_refund/` instead of AUN's
  `/projector-price/` and `/spare-parts/`.

## How it was merged

This was a real three-way merge, not a re-port. I reconstructed AUN 1.8.3 exactly from what was
available, then applied AUN's two releases on top of Kohthai 2.0.0.

- **Merge conflicts:** only two, and both were resolved by hand: the file header, and one line
  where the 1.10.0 code changed the defaults closing from `];` to `]);`.
- **Adaptation check:** I checked every line of Kohthai's 2.0.0 adaptations, 112 in total. **All
  survived** except four I changed on purpose: the version, the description, the engine note, and
  `bn_available()`, which I made public so the popup can use it.
- **Tests:** I ported AUN's 1.9.0 tests (12 checks for campaign-vs-sale priority) into Kohthai's
  harness, and AUN's popup tests as a new file, `test-kohthai-campaign-popup.php`.

---

## Install

1. Plugins → Add New → Upload Plugin → `kohthai-campaign-bar.zip` → replace current.
2. **Clear the WP Rocket cache.**
3. Settings → Kohthai Campaign Bar:
   - Check the new **"When both are running"** setting is what you want. The default is
     **campaign first**.
   - To use the popup, open **Campaign Popup Banner**: choose the image, the link and the coupon
     code, tick **Show the popup**, and **Save**. Then click **Preview on the site**.
4. **If you ever pasted a Flatsome `[lightbox auto_open…]` popup** into Flatsome → Advanced →
   Global Settings → Footer Scripts, delete it, or visitors will get two popups. The settings page
   shows a warning if it finds one.

**Image sizes:**
- **Main image:** square, about 1080 × 1080.
- **Phone image (optional):** taller, about 1080 × 1350.

**Analytics:** if you track popup events in Google Tag Manager, the dataLayer event is called
`kohthai_campaign_popup`.
