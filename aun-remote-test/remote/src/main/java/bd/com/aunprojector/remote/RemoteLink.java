package bd.com.aunprojector.remote;

/** One way of getting key presses to the projector (BLE accessory or classic Bluetooth keyboard). */
@android.annotation.TargetApi(26)
interface RemoteLink {
    boolean isRunning();
    boolean isConnected();
    void stop();

    void keyDown(int usage, int modifiers);
    void keyUp();
    void consumerDown(int usage);
    void consumerUp();
    void mouseMove(int dx, int dy);
    void mouseScroll(int wheel);
    void mouseButton(boolean down);

    /** Types text with key down/up pairs. Returns how many characters could not be typed. */
    default int typeText(String text) {
        int skipped = 0;
        for (int i = 0; i < text.length(); i++) {
            int[] k = Hid.forChar(text.charAt(i));
            if (k == null) { skipped++; continue; }
            keyDown(k[0], k[1]);
            keyUp();
        }
        return skipped;
    }
}
