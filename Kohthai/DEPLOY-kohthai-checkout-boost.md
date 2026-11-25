# Kohthai Checkout Boost 1.1.0: how to update

File: `Kohthai\kohthai-checkout-boost.zip` (1.1.0 replaces 1.0.0)

1. WordPress admin → Plugins → Add New → Upload Plugin → choose the zip → **Replace current with uploaded**.
2. WP Rocket → Clear cache.
3. Test on your phone: add a bag to the cart and open checkout.
   - It should be the normal WooCommerce checkout (First name, Last name, Street address, Apartment, Town/City, District, Phone).
   - The **Country / Region** and **Postcode** boxes are gone.
   - Email shows "(optional)".
   - **District list still opens with Bangladesh districts.** This is the one thing to check carefully.
   - Place an order with no email, then cancel it in WooCommerce.

## What changed from 1.0.0
Removed: the "Full name" box, the Bangla labels, the moved phone box, the mobile-number check, the "Confirm on WhatsApp" box on the thank-you page.
Kept: Country hidden (every order is saved as Bangladesh), Postcode hidden, Email optional.
Switches: WooCommerce → Checkout Boost. Turn all three off and you get stock WooCommerce.

Tested on the local test site: 30 passed / 0 failed (`Kohthai\test-kohthai-checkout-boost.php`). This includes a real WooCommerce check that an order with no email and no postcode is accepted.
