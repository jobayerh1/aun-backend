package bd.com.aunprojector.remote;

/**
 * The projector remote's extra keys (input, menu, lens focus), PER MODEL. Each model's firmware
 * maps its IR remote differently, so a model gets a button only once its own remote has been
 * traced with AUN Key Inspector. Models not listed here show no extra buttons.
 *
 * Specs: "k:XX" = keyboard usage, "c:XXXX" = consumer usage (see Hid). null = no such button.
 * How to add a model: run Key Inspector on it, press the IR remote's keys, note each key's
 * Linux scan code, and pick the HID usage the Linux HID driver turns into that same scan code.
 */
@android.annotation.TargetApi(26)
final class ModelKeys {

    final String focusIn, focusOut, input, menu;

    private ModelKeys(String focusIn, String focusOut, String input, String menu) {
        this.focusIn = focusIn;
        this.focusOut = focusOut;
        this.input = input;
        this.menu = menu;
    }

    static final ModelKeys NONE = new ModelKeys(null, null, null, null);

    /** Keys given by the host app (AUN Care gets them per model from the website), already checked. */
    static ModelKeys of(String focusIn, String focusOut, String input, String menu) {
        if (focusIn == null || focusOut == null) { focusIn = null; focusOut = null; } // a pair or nothing
        return new ModelKeys(focusIn, focusOut, input, menu);
    }

    /**
     * A32 Pro and A005: the same IR remote (Allwinner "sunxi-ir", traced on A32 Pro 2026-12-06,
     * all four keys confirmed working from the app on A32 Pro the same day):
     *  Focus +  = F9  (Linux scan 67)  -> keyboard F9  0x42 gives the same scan code
     *  Focus -  = F10 (Linux scan 68)  -> keyboard F10 0x43
     *    (first shipped the other way round in 0.8.0-0.8.2; the owner found + and - reversed)
     *  Menu     = MENU (scan 139)      -> consumer Menu 0x40 (Linux KEY_MENU 139)
     *  Input    = TV_INPUT (scan 377)  -> consumer 0x89 (Linux KEY_TV 377)
     * (OLD A005 only; the new "A005S" is HiSilicon, see forProjector.) A005 uses the classic
     * keyboard link; it sends the same keyboard/consumer reports.
     */
    private static final ModelKeys A32_PRO_A005 = new ModelKeys("k:42", "k:43", "c:0089", "c:0040");

    /**
     * A004 Pro (HiSilicon Hi3751V350, Android 9, traced 2026-12-06). Its IR remote sends its own
     * scan codes (Input 250 KEY_SOURCE, Focus+ 620 ELECTRIC_FOCUS_R, Focus- 619 ELECTRIC_FOCUS_L,
     * Menu 139), but a Bluetooth keyboard goes through the vendor Generic.kl, which the maker
     * extended for Bluetooth remotes:
     *   key 186 (F16)       ELECTRIC_FOCUS_R  -> Focus +  = keyboard F16 0x6B
     *   key 190 (F20)       ELECTRIC_FOCUS_L  -> Focus -  = keyboard F20 0x6F (needs the report
     *                                            map up to 0x73 and a re-pair, see Hid)
     *   key 399 (KEY_GREEN) KEY_SOURCE        -> Input    = consumer 0x6A (Linux KEY_GREEN)
     *   key 139             MENU              -> Menu     = consumer 0x40
     * (Its key 164 = AUTO_FOCUS: consumer Play/Pause 0xCD would trigger auto focus there.)
     * The phone's input device there advertised codes 399 and 139 (checked in the report).
     */
    private static final ModelKeys A004_PRO = new ModelKeys("k:6B", "k:6F", "c:006A", "c:0040");

    /**
     * U002 Pro (MediaTek mt5873, Android 13, traced 2026-12-06). The phone's Bluetooth keyboard
     * uses the stock Generic.kl there, which has MENU (139) but no MOTOR_FF/FR (focus), TV_INPUT
     * or SETTINGS. Its maker's Vendor_000e_Product_3412.kl has them all, but pairing under that ID
     * loses every letter key (no typing or paste); the owner chose typing (2026-12-06), and no
     * helper app on the projector. So: Menu only. Focus, Input and Settings stay hidden.
     */
    private static final ModelKeys U002_PRO = new ModelKeys(null, null, null, "c:0040");

    /**
     * The NEW A005 (2026 casing, Bluetooth name "A005S-xxxx") is NOT the old A005 inside: it is
     * the A004 Pro's platform (HiSilicon Hi3751V350, Android 9, traced 2026-12-07). Same IR codes
     * (Input 250, Focus+ 620, Focus- 619, Menu 139) and the same vendor Generic.kl lines (186 F16
     * ELECTRIC_FOCUS_R, 190 F20 ELECTRIC_FOCUS_L, 399 KEY_SOURCE, 139 MENU, 164 AUTO_FOCUS), and
     * the phone's keyboard there ("Pixel 9", 00e0:4112) goes through that Generic.kl. So it takes
     * the A004 Pro map. Both A005s are sold as "A005"; the Bluetooth name tells them apart.
     */
    static ModelKeys forProjector(String model, String btName) {
        if ("A005".equals(model) && btName != null && btName.toUpperCase(java.util.Locale.US).startsWith("A005S")) {
            return A004_PRO;
        }
        return forModel(model);
    }

    static ModelKeys forModel(String model) {
        if ("A32 Pro".equals(model) || "A005".equals(model)) return A32_PRO_A005;
        if ("A004 Pro".equals(model)) return A004_PRO;
        if ("U002 Pro".equals(model)) return U002_PRO;
        return NONE;
    }

    boolean hasFocus() { return focusIn != null && focusOut != null; }

    boolean any() { return hasFocus() || input != null || menu != null; }
}
