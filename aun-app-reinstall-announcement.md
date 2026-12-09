# Moving website installs to Google Play — launch-day notice

**Use this on launch day, after Google publishes the listing.**

Owner decision (2026-12-08): **everyone moves to Google Play. No offline APK is kept**, not even a
private support link.

Why website users must reinstall once: Google signs the Play copy with Google's own key, so Google
Play cannot update a copy installed from our website. It only offers **Uninstall** (seen on the
owner's phone, 2026-12-08). Their data is on our server and comes back when they sign in with the
same number.

Website users are on **2.6.0 or older**: no phone remote, no repair quotes. So the message sells the
new version instead of apologising for the reinstall.

## Where the message goes: the update notice, NOT the Announcement card

| | Who sees it | Use it? |
|---|---|---|
| **AUN App → Settings → Announcement** | **Everyone**, including people who already installed from Play. "Uninstall this app" would confuse them. | ❌ Leave it **empty** |
| **AUN App → Settings → Latest version + What's new** | Only copies **older** than the latest version, i.e. website users. Play users are already on the latest, so they never see it. | ✅ Use this |

How it behaves in the old app:
- the update sheet with the "What's new" text pops up once;
- an "Update available" card stays on the home screen on every launch until they move;
- the Update button opens the Play listing, because `/get-aun-care-app/` redirects there. On a
  website copy Play shows **Uninstall**; after tapping it, the same page shows **Install**. So
  even someone who skipped the text gets through.

## Launch-day order (do these in this order)

1. In a private browser window, open
   `https://play.google.com/store/apps/details?id=bd.com.aunprojector.aun_app`
   and check it shows **Install** (not "not found").
2. **Settings → AUN Care App → tick "The app is live on Google Play" → Save.** Then WP Rocket →
   Clear cache. The website, footer QR code and `/get-aun-care-app/` now all lead to Google Play,
   and the website no longer serves the APK at all.
3. **AUN App → Settings → App version**:
   - **APK download URL** = `https://aun-projector.com.bd/get-aun-care-app/` (redirects to Play, so
     old app versions' Update button opens the Play listing);
   - **Latest version code** = the Play build's code, **exactly** — whatever Play Console shows for
     the live release (the obfuscated rebuild is 2.8.0+149 → `149`; the older 2.8.0+148 → `148`). Not higher:
     a higher number would show the notice to Play users too;
   - **Latest version name** = `2.8.0`;
   - **What's new** = the text below;
   - **Minimum version code**: leave as it is (no forced update; owner chose gentle).
4. **AUN App → Settings → Announcement** = **empty**.
5. **A day later, once Play installs work:** delete the APK file(s) in
   `wp-content/uploads/app/` (`*.apk` / `*.pkg`) and
   `wp-content/mu-plugins/aun-app-apk-download.php` from the server (File Manager), then
   clear WP Rocket's cache.

---

## "What's new" text (Bangla first, then English — one field)

```
নতুন AUN Care এখন Google Play-তে!
• ফোনই এখন আপনার প্রজেক্টরের রিমোট (সমর্থিত মডেলে)
• রিপেয়ারের খরচ দেখে অ্যাপেই অনুমোদন ও পেমেন্ট করুন

আপডেট পেতে: ১. এই অ্যাপটি আনইনস্টল করুন  ২. Google Play থেকে "AUN Care Bangladesh" ইনস্টল করুন  ৩. একই নম্বরে লগইন করুন — প্রজেক্টর, ওয়ারেন্টি, রিপেয়ার সব আগের মতোই থাকবে।

New AUN Care is now on Google Play!
• Your phone is now your projector's remote (supported models)
• See repair quotes, approve and pay right in the app

To update: 1. Uninstall this app  2. Install "AUN Care Bangladesh" from Google Play  3. Sign in with the same number — your projectors, warranty and repairs are all still there.
```

Keep the order: **uninstall first.** Tapping Install on Play while the website copy is still on
the phone shows only "Uninstall", and people think Play is broken.

## ⚠️ When the NEXT version (2.8.1+) goes to Play

Raising "Latest version code" shows the new "What's new" to Play users **and** to any website users
still left. Until website installs have died out, end every new "What's new" with the same line:

```
ওয়েবসাইট থেকে ইনস্টল করে থাকলে: আগে এই অ্যাপটি আনইনস্টল করুন, তারপর Google Play থেকে ইনস্টল করে একই নম্বরে লগইন করুন।
Installed from our website? Uninstall this app first, then install it from Google Play and sign in with the same number.
```

## Support replies

- **"Play shows only Uninstall" / "can't update from Play"** → that is the website copy. Tap
  Uninstall, then Install on the same Play page, and sign in with the same number. Nothing is lost.
- **"My phone has no Google Play"** (rare, e.g. newer Huawei) → the app is Google Play only now.
  Warranty, repair tracking and support all still work on the website and WhatsApp.
- **"Where is the remote?"** → open the projector in the app → **Use your phone as the remote**.
  It only appears for supported models, on Android 8+ with Bluetooth.
