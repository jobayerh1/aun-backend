package bd.com.aunprojector.remote;

/**
 * The HID "report map" (what kind of device we claim to be) and the key codes we send.
 *
 * We are one device with three parts, each its own report:
 *   1 = keyboard        (arrows, Enter = OK, letters for typing, Backspace)
 *   2 = consumer keys   (Back, Home, Menu, volume, mute, media keys)
 *   3 = mouse           (touchpad pointer, click, scroll wheel)
 *
 * Android on the projector turns these into its own key events through the standard
 * Linux HID tables, exactly as it does for any Bluetooth keyboard or remote:
 *   keyboard arrows -> DPAD_UP/DOWN/LEFT/RIGHT, Enter -> ENTER (acts as OK)
 *   consumer 0x0224 AC Back -> BACK, 0x0223 AC Home -> HOME, 0x0040 Menu -> MENU
 *   0x00E9/0x00EA -> VOLUME_UP/DOWN, 0x00E2 -> VOLUME_MUTE, 0x00CD -> MEDIA_PLAY_PAUSE
 */
@android.annotation.TargetApi(26)
final class Hid {
    private Hid() {}

    static final int ID_KEYBOARD = 1;
    static final int ID_CONSUMER = 2;
    static final int ID_MOUSE = 3;

    static final byte[] REPORT_MAP = bytes(
            // ---- Keyboard, report 1 ----
            0x05, 0x01,       // Usage Page (Generic Desktop)
            0x09, 0x06,       // Usage (Keyboard)
            0xA1, 0x01,       // Collection (Application)
            0x85, ID_KEYBOARD, //  Report ID 1
            0x05, 0x07,       //  Usage Page (Keyboard/Keypad)
            0x19, 0xE0,       //  Usage Minimum (Left Control)
            0x29, 0xE7,       //  Usage Maximum (Right GUI)
            0x15, 0x00,       //  Logical Minimum (0)
            0x25, 0x01,       //  Logical Maximum (1)
            0x75, 0x01,       //  Report Size (1)
            0x95, 0x08,       //  Report Count (8)
            0x81, 0x02,       //  Input (Data, Var, Abs)  -> modifier byte
            0x95, 0x01,       //  Report Count (1)
            0x75, 0x08,       //  Report Size (8)
            0x81, 0x01,       //  Input (Const)           -> reserved byte
            0x95, 0x06,       //  Report Count (6)
            0x75, 0x08,       //  Report Size (8)
            0x15, 0x00,       //  Logical Minimum (0)
            // Up to F24 (0x73), not just 0x65: A004 Pro's lens focus is F16/F20 (0x6B/0x6F).
            // The report layout is unchanged; a projector paired with the old 0x65 map keeps
            // working but needs re-pairing before F13-F24 reach it.
            0x25, 0x73,       //  Logical Maximum (115)
            0x05, 0x07,       //  Usage Page (Keyboard/Keypad)
            0x19, 0x00,       //  Usage Minimum (0)
            0x29, 0x73,       //  Usage Maximum (115)
            0x81, 0x00,       //  Input (Data, Array)     -> 6 key slots
            0xC0,             // End Collection

            // ---- Consumer control, report 2 ----
            0x05, 0x0C,       // Usage Page (Consumer)
            0x09, 0x01,       // Usage (Consumer Control)
            0xA1, 0x01,       // Collection (Application)
            0x85, ID_CONSUMER, //  Report ID 2
            0x15, 0x00,       //  Logical Minimum (0)
            0x26, 0xFF, 0x03, //  Logical Maximum (1023)
            0x19, 0x00,       //  Usage Minimum (0)
            0x2A, 0xFF, 0x03, //  Usage Maximum (1023)
            0x75, 0x10,       //  Report Size (16)
            0x95, 0x01,       //  Report Count (1)
            0x81, 0x00,       //  Input (Data, Array)
            0xC0,             // End Collection

            // ---- Mouse, report 3 ----
            0x05, 0x01,       // Usage Page (Generic Desktop)
            0x09, 0x02,       // Usage (Mouse)
            0xA1, 0x01,       // Collection (Application)
            0x85, ID_MOUSE,   //  Report ID 3
            0x09, 0x01,       //  Usage (Pointer)
            0xA1, 0x00,       //  Collection (Physical)
            0x05, 0x09,       //   Usage Page (Buttons)
            0x19, 0x01,       //   Usage Minimum (1)
            0x29, 0x03,       //   Usage Maximum (3)
            0x15, 0x00,       //   Logical Minimum (0)
            0x25, 0x01,       //   Logical Maximum (1)
            0x95, 0x03,       //   Report Count (3)
            0x75, 0x01,       //   Report Size (1)
            0x81, 0x02,       //   Input (Data, Var, Abs)  -> 3 buttons
            0x95, 0x01,       //   Report Count (1)
            0x75, 0x05,       //   Report Size (5)
            0x81, 0x01,       //   Input (Const)           -> padding
            0x05, 0x01,       //   Usage Page (Generic Desktop)
            0x09, 0x30,       //   Usage (X)
            0x09, 0x31,       //   Usage (Y)
            0x09, 0x38,       //   Usage (Wheel)
            0x15, 0x81,       //   Logical Minimum (-127)
            0x25, 0x7F,       //   Logical Maximum (127)
            0x75, 0x08,       //   Report Size (8)
            0x95, 0x03,       //   Report Count (3)
            0x81, 0x06,       //   Input (Data, Var, Rel)
            0xC0,             //  End Collection
            0xC0              // End Collection
    );

    // Keyboard usages
    static final int KEY_ENTER = 0x28;
    static final int KEY_ESCAPE = 0x29;
    static final int KEY_BACKSPACE = 0x2A;
    static final int KEY_RIGHT = 0x4F;
    static final int KEY_LEFT = 0x50;
    static final int KEY_DOWN = 0x51;
    static final int KEY_UP = 0x52;
    static final int MOD_LEFT_SHIFT = 0x02;

    // Consumer usages
    static final int CC_POWER = 0x0030;      // -> Android POWER (what the projector's own remote sends)
    static final int CC_MENU = 0x0040;       // -> Linux KEY_MENU 139 -> MENU. Model extras: see ModelKeys.
    static final int CC_NEXT = 0x00B5;
    static final int CC_PREV = 0x00B6;
    static final int CC_PLAY_PAUSE = 0x00CD;
    static final int CC_MUTE = 0x00E2;
    static final int CC_VOL_UP = 0x00E9;
    static final int CC_VOL_DOWN = 0x00EA;
    static final int CC_HOME = 0x0223;
    static final int CC_BACK = 0x0224;

    // ---- Key "specs": a key written as text so it can be saved, e.g. "k:3A" (keyboard F1), "c:022D" (consumer)

    static boolean isConsumer(String spec) { return spec != null && spec.startsWith("c:"); }

    static int usage(String spec) { return Integer.parseInt(spec.substring(2), 16); }

    /** US-layout keyboard usage + modifier for one character, or null if we can't type it. */
    static int[] forChar(char c) {
        if (c >= 'a' && c <= 'z') return new int[]{0x04 + (c - 'a'), 0};
        if (c >= 'A' && c <= 'Z') return new int[]{0x04 + (c - 'A'), MOD_LEFT_SHIFT};
        if (c >= '1' && c <= '9') return new int[]{0x1E + (c - '1'), 0};
        if (c == '0') return new int[]{0x27, 0};
        switch (c) {
            case '\n': return new int[]{KEY_ENTER, 0};
            case ' ': return new int[]{0x2C, 0};
            case '-': return new int[]{0x2D, 0};
            case '_': return new int[]{0x2D, MOD_LEFT_SHIFT};
            case '=': return new int[]{0x2E, 0};
            case '+': return new int[]{0x2E, MOD_LEFT_SHIFT};
            case '[': return new int[]{0x2F, 0};
            case '{': return new int[]{0x2F, MOD_LEFT_SHIFT};
            case ']': return new int[]{0x30, 0};
            case '}': return new int[]{0x30, MOD_LEFT_SHIFT};
            case '\\': return new int[]{0x31, 0};
            case '|': return new int[]{0x31, MOD_LEFT_SHIFT};
            case ';': return new int[]{0x33, 0};
            case ':': return new int[]{0x33, MOD_LEFT_SHIFT};
            case '\'': return new int[]{0x34, 0};
            case '"': return new int[]{0x34, MOD_LEFT_SHIFT};
            case '`': return new int[]{0x35, 0};
            case '~': return new int[]{0x35, MOD_LEFT_SHIFT};
            case ',': return new int[]{0x36, 0};
            case '<': return new int[]{0x36, MOD_LEFT_SHIFT};
            case '.': return new int[]{0x37, 0};
            case '>': return new int[]{0x37, MOD_LEFT_SHIFT};
            case '/': return new int[]{0x38, 0};
            case '?': return new int[]{0x38, MOD_LEFT_SHIFT};
            case '!': return new int[]{0x1E, MOD_LEFT_SHIFT};
            case '@': return new int[]{0x1F, MOD_LEFT_SHIFT};
            case '#': return new int[]{0x20, MOD_LEFT_SHIFT};
            case '$': return new int[]{0x21, MOD_LEFT_SHIFT};
            case '%': return new int[]{0x22, MOD_LEFT_SHIFT};
            case '^': return new int[]{0x23, MOD_LEFT_SHIFT};
            case '&': return new int[]{0x24, MOD_LEFT_SHIFT};
            case '*': return new int[]{0x25, MOD_LEFT_SHIFT};
            case '(': return new int[]{0x26, MOD_LEFT_SHIFT};
            case ')': return new int[]{0x27, MOD_LEFT_SHIFT};
            default: return null;
        }
    }

    private static byte[] bytes(int... v) {
        byte[] out = new byte[v.length];
        for (int i = 0; i < v.length; i++) out[i] = (byte) v[i];
        return out;
    }
}
