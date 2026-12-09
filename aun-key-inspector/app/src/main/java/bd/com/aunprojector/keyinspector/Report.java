package bd.com.aunprojector.keyinspector;

import android.content.Context;
import android.content.pm.ActivityInfo;
import android.content.pm.ApplicationInfo;
import android.content.pm.ComponentInfo;
import android.content.pm.PackageInfo;
import android.content.pm.PackageManager;
import android.content.pm.ServiceInfo;
import android.os.Build;
import android.view.InputDevice;

import java.io.BufferedReader;
import java.io.File;
import java.io.FileReader;
import java.io.InputStreamReader;
import java.util.ArrayList;
import java.util.Arrays;
import java.util.List;
import java.util.Locale;
import java.util.regex.Pattern;

/**
 * Everything about the projector that helps find the Focus key: the IR remote's input device and
 * its key-layout file (which Linux key each IR button becomes, and which Android key that is),
 * system properties, and the apps that might drive the focus motor.
 */
final class Report {

    private static final String[] KEYLAYOUT_DIRS = {
            "/odm/usr/keylayout", "/vendor/usr/keylayout", "/product/usr/keylayout",
            "/system/usr/keylayout", "/data/system/devices/keylayout"};

    /** Words that point at focus / lens / keystone handling, or the projector's own system apps. */
    private static final Pattern APP_WORDS = Pattern.compile(
            "focus|motor|keystone|trapez|correct|calib|lens|zoom|project|proj\\b|factory|aun|" +
            "mstar|amlogic|droidlogic|rockchip|allwinner|softwinner|hisilicon|realtek|mediatek|" +
            "ir\\b|irkey|remote|keyevent|hotkey|keyhandler|tvsettings|tvserver|tv\\.settings|" +
            "systemui|settings|launcher|ota|update", Pattern.CASE_INSENSITIVE);

    private Report() {}

    static String build(Context c) {
        StringBuilder b = new StringBuilder(64_000);
        b.append("AUN Key Inspector report\n");
        b.append("========================\n\n");

        section(b, "Projector");
        b.append("Model:        ").append(Build.MANUFACTURER).append(" / ").append(Build.BRAND)
                .append(" / ").append(Build.MODEL).append(" (").append(Build.DEVICE).append(")\n");
        b.append("Board:        ").append(Build.BOARD).append(" / hardware ").append(Build.HARDWARE).append('\n');
        b.append("Android:      ").append(Build.VERSION.RELEASE).append(" (API ").append(Build.VERSION.SDK_INT).append(")\n");
        b.append("Build:        ").append(Build.DISPLAY).append('\n');
        b.append("Fingerprint:  ").append(Build.FINGERPRINT).append("\n\n");

        section(b, "Keys seen this session");
        b.append(KeyLog.watcherOn ? "Key watcher: ON (keys the system takes are seen too)\n"
                : "Key watcher: OFF (keys the system takes before apps are NOT seen)\n");
        String keys = KeyLog.all();
        b.append(keys.isEmpty() ? "(none yet)\n" : keys).append('\n');

        section(b, "Input devices");
        List<String> wantedLayouts = new ArrayList<>();
        for (int id : InputDevice.getDeviceIds()) {
            InputDevice d = InputDevice.getDevice(id);
            if (d == null) continue;
            b.append(String.format(Locale.US, "#%d \"%s\"  vendor=0x%04x product=0x%04x  sources=0x%x  keyboard=%s%s\n",
                    id, d.getName(), d.getVendorId(), d.getProductId(), d.getSources(),
                    d.getKeyboardType() == InputDevice.KEYBOARD_TYPE_ALPHABETIC ? "alphabetic"
                            : d.getKeyboardType() == InputDevice.KEYBOARD_TYPE_NON_ALPHABETIC ? "keys" : "none",
                    d.isVirtual() ? "  (virtual)" : ""));
            b.append("     descriptor ").append(d.getDescriptor()).append('\n');
            wantedLayouts.add(String.format(Locale.US, "Vendor_%04x_Product_%04x", d.getVendorId(), d.getProductId()));
            wantedLayouts.add(d.getName().replaceAll("[^A-Za-z0-9_\\-]", "_"));
        }
        b.append('\n');

        section(b, "Global keys (the system sends these to an app before any screen gets them)");
        b.append(globalKeys()).append('\n');

        section(b, "Accessibility services (can take keys before apps)");
        b.append(accessibility(c)).append('\n');

        section(b, "/proc/bus/input/devices");
        b.append(readFile(new File("/proc/bus/input/devices"), 400)).append('\n');

        section(b, "Key layout files (which IR button becomes which Android key)");
        for (String dir : KEYLAYOUT_DIRS) {
            File f = new File(dir);
            String[] names = f.list();
            if (names == null) {
                b.append(dir).append(": ").append(f.exists() ? "(can't read)" : "(none)").append('\n');
                continue;
            }
            Arrays.sort(names);
            b.append(dir).append(": ").append(names.length).append(" files\n    ")
                    .append(String.join(", ", names)).append('\n');
        }
        b.append('\n');
        for (String dir : KEYLAYOUT_DIRS) {
            String[] names = new File(dir).list();
            if (names == null) continue;
            Arrays.sort(names);
            for (String n : names) {
                if (!n.endsWith(".kl")) continue;
                String base = n.substring(0, n.length() - 3);
                // Vendor_xxxx files in /system are stock Android game pads: print those only when a
                // device here matches. Files on /vendor and /odm were added by the projector's
                // maker (often for its own Bluetooth remote, with keys like focus or input that the
                // generic layout lacks): always print them.
                boolean matches = containsIgnoreCase(wantedLayouts, base);
                boolean maker = dir.startsWith("/vendor") || dir.startsWith("/odm");
                if (n.startsWith("Vendor_") && !matches && !maker) continue;
                b.append("----- ").append(dir).append('/').append(n).append(matches ? "   <- used by a device above" : "")
                        .append(" -----\n");
                b.append(readFile(new File(dir, n), 1500)).append('\n');
            }
        }

        section(b, "System properties");
        b.append(run("getprop", 3000)).append('\n');

        section(b, "Apps that may handle focus, keys or the projector");
        PackageManager pm = c.getPackageManager();
        List<PackageInfo> pkgs;
        int flags = PackageManager.GET_ACTIVITIES | PackageManager.GET_SERVICES | PackageManager.GET_RECEIVERS;
        try {
            pkgs = pm.getInstalledPackages(flags);
        } catch (RuntimeException e) {
            // Some system builds have too many components for one call; list names only.
            pkgs = pm.getInstalledPackages(0);
        }
        pkgs.sort((x, y) -> x.packageName.compareTo(y.packageName));
        List<String> all = new ArrayList<>();
        for (PackageInfo p : pkgs) {
            boolean system = p.applicationInfo != null
                    && (p.applicationInfo.flags & ApplicationInfo.FLAG_SYSTEM) != 0;
            String label = p.applicationInfo == null ? "" : String.valueOf(pm.getApplicationLabel(p.applicationInfo));
            all.add((system ? "[sys] " : "      ") + p.packageName + "  \"" + label + "\"  v" + p.versionName);
            if (!APP_WORDS.matcher(p.packageName + " " + label).find() || isGoogleStock(p.packageName)) continue;
            b.append(system ? "[sys] " : "      ").append(p.packageName).append("  \"").append(label)
                    .append("\"  v").append(p.versionName).append('\n');
            components(b, "activity", p.activities);
            components(b, "service ", p.services);
            components(b, "receiver", p.receivers);
        }
        b.append('\n');

        section(b, "All installed apps (" + all.size() + ")");
        for (String s : all) b.append(s).append('\n');
        return b.toString();
    }

    /** The framework's global_keys.xml (often changed by the maker): key -> component it goes to. */
    private static String globalKeys() {
        StringBuilder b = new StringBuilder();
        try {
            android.content.res.Resources r = android.content.res.Resources.getSystem();
            int id = r.getIdentifier("global_keys", "xml", "android");
            if (id == 0) return "(no global_keys list)\n";
            try (android.content.res.XmlResourceParser x = r.getXml(id)) {
                int ev;
                while ((ev = x.next()) != org.xmlpull.v1.XmlPullParser.END_DOCUMENT) {
                    if (ev != org.xmlpull.v1.XmlPullParser.START_TAG || !"key".equals(x.getName())) continue;
                    for (int i = 0; i < x.getAttributeCount(); i++) {
                        b.append(i == 0 ? "" : "  ").append(x.getAttributeName(i)).append('=').append(x.getAttributeValue(i));
                    }
                    b.append('\n');
                }
            }
        } catch (Exception e) {
            b.append("(can't read: ").append(e).append(")\n");
        }
        return b.length() == 0 ? "(empty)\n" : b.toString();
    }

    private static String accessibility(Context c) {
        StringBuilder b = new StringBuilder();
        String enabled = android.provider.Settings.Secure.getString(c.getContentResolver(),
                android.provider.Settings.Secure.ENABLED_ACCESSIBILITY_SERVICES);
        b.append("Enabled: ").append(enabled == null || enabled.isEmpty() ? "(none)" : enabled).append('\n');
        try {
            android.view.accessibility.AccessibilityManager am =
                    (android.view.accessibility.AccessibilityManager) c.getSystemService(Context.ACCESSIBILITY_SERVICE);
            for (android.accessibilityservice.AccessibilityServiceInfo i : am.getInstalledAccessibilityServiceList()) {
                boolean keys = (i.flags & android.accessibilityservice.AccessibilityServiceInfo.FLAG_REQUEST_FILTER_KEY_EVENTS) != 0
                        || (i.getCapabilities() & android.accessibilityservice.AccessibilityServiceInfo.CAPABILITY_CAN_REQUEST_FILTER_KEY_EVENTS) != 0;
                b.append(i.getId()).append(keys ? "   TAKES KEYS" : "").append('\n');
            }
        } catch (RuntimeException e) {
            b.append("(can't list: ").append(e.getMessage()).append(")\n");
        }
        return b.toString();
    }

    private static boolean isGoogleStock(String pkg) {
        return pkg.startsWith("com.google.android.") && !pkg.contains("tv");
    }

    private static void components(StringBuilder b, String kind, ComponentInfo[] list) {
        if (list == null) return;
        for (ComponentInfo ci : list) {
            b.append("      ").append(kind).append(' ').append(ci.name.replace(ci.packageName, ""));
            if (ci.exported) b.append("   EXPORTED");
            String perm = ci instanceof ActivityInfo ? ((ActivityInfo) ci).permission
                    : ci instanceof ServiceInfo ? ((ServiceInfo) ci).permission : null;
            if (perm != null) b.append("   needs ").append(perm);
            b.append('\n');
        }
    }

    private static boolean containsIgnoreCase(List<String> list, String s) {
        for (String x : list) if (x.equalsIgnoreCase(s)) return true;
        return false;
    }

    private static void section(StringBuilder b, String title) {
        b.append("### ").append(title).append('\n');
    }

    private static String readFile(File f, int maxLines) {
        StringBuilder b = new StringBuilder();
        try (BufferedReader r = new BufferedReader(new FileReader(f))) {
            String line;
            int n = 0;
            while ((line = r.readLine()) != null) {
                if (++n > maxLines) { b.append("... (cut)\n"); break; }
                b.append(line).append('\n');
            }
        } catch (Exception e) {
            b.append("(can't read: ").append(e.getMessage()).append(")\n");
        }
        return b.toString();
    }

    private static String run(String cmd, int maxLines) {
        StringBuilder b = new StringBuilder();
        try {
            Process p = Runtime.getRuntime().exec(cmd);
            try (BufferedReader r = new BufferedReader(new InputStreamReader(p.getInputStream()))) {
                String line;
                int n = 0;
                while ((line = r.readLine()) != null) {
                    if (++n > maxLines) { b.append("... (cut)\n"); break; }
                    b.append(line).append('\n');
                }
            }
            p.destroy();
        } catch (Exception e) {
            b.append("(can't run ").append(cmd).append(": ").append(e.getMessage()).append(")\n");
        }
        return b.toString();
    }
}
