package bd.com.aunprojector.keyinspector;

import android.app.Activity;
import android.app.AlertDialog;
import android.content.ContentValues;
import android.content.Context;
import android.content.Intent;
import android.net.Uri;
import android.os.Build;
import android.os.Environment;
import android.os.Handler;
import android.os.Looper;
import android.os.storage.StorageManager;
import android.os.storage.StorageVolume;
import android.provider.MediaStore;
import android.widget.Toast;

import java.io.File;
import java.io.FileOutputStream;
import java.io.OutputStream;
import java.nio.charset.StandardCharsets;
import java.text.SimpleDateFormat;
import java.util.ArrayList;
import java.util.Date;
import java.util.List;
import java.util.Locale;

/**
 * "Where should the report go?" A USB flash drive is offered by name, written straight onto
 * it (Download folder of the drive), because many projectors have no file picker app. The
 * projector's own Download folder and, when it exists, the system file picker are offered too.
 */
final class Exporter {

    static final int REQ_CREATE = 41;

    private static final Handler main = new Handler(Looper.getMainLooper());
    /** Report waiting for the file picker's answer. */
    private static String pending;

    private interface Target { String save(String text) throws Exception; }

    private Exporter() {}

    static String fileName() {
        return "AUN-key-report-" + new SimpleDateFormat("yyyyMMdd-HHmmss", Locale.US).format(new Date()) + ".txt";
    }

    /** Shows the choice of places and saves the report to the one picked. */
    static void choose(Activity a, String report) {
        List<String> labels = new ArrayList<>();
        List<Target> targets = new ArrayList<>();
        addRemovable(a, labels, targets);
        labels.add("Projector storage (Download folder)");
        targets.add(text -> Ui.save(a, text));
        Intent pick = createIntent();
        boolean hasPicker = pick.resolveActivity(a.getPackageManager()) != null;
        if (hasPicker) {
            labels.add("Choose a place with the file picker…");
            targets.add(null);
        }
        boolean anyUsb = targets.size() > (hasPicker ? 2 : 1);
        new AlertDialog.Builder(a)
                .setTitle(anyUsb ? "Save the report to" : "Save the report to (no USB drive found)")
                .setItems(labels.toArray(new String[0]), (d, which) -> {
                    Target t = targets.get(which);
                    if (t == null) {
                        pending = report;
                        a.startActivityForResult(pick, REQ_CREATE);
                    } else {
                        run(a, t, report);
                    }
                })
                .setNegativeButton("Cancel", null)
                .show();
    }

    /** Call from the activity's onActivityResult. */
    static boolean onResult(Activity a, int requestCode, int resultCode, Intent data) {
        if (requestCode != REQ_CREATE) return false;
        String report = pending;
        pending = null;
        if (resultCode != Activity.RESULT_OK || data == null || data.getData() == null || report == null) return true;
        Uri uri = data.getData();
        run(a, text -> {
            try (OutputStream o = a.getContentResolver().openOutputStream(uri)) {
                if (o == null) throw new IllegalStateException("can't write there");
                o.write(text.getBytes(StandardCharsets.UTF_8));
            }
            return "the place you picked";
        }, report);
        return true;
    }

    private static Intent createIntent() {
        return new Intent(Intent.ACTION_CREATE_DOCUMENT)
                .addCategory(Intent.CATEGORY_OPENABLE)
                .setType("text/plain")
                .putExtra(Intent.EXTRA_TITLE, fileName());
    }

    private static void run(Activity a, Target t, String report) {
        new Thread(() -> {
            String msg;
            try {
                msg = "Saved to " + t.save(report);
            } catch (Exception e) {
                msg = "Couldn't save: " + e.getMessage();
            }
            String m = msg;
            main.post(() -> {
                KeyLog.line(m);
                Toast.makeText(a, m, Toast.LENGTH_LONG).show();
            });
        }).start();
    }

    // ------------------------------------------------------------------ USB drives / SD cards

    private static void addRemovable(Context c, List<String> labels, List<Target> targets) {
        try {
            if (Build.VERSION.SDK_INT >= 30) {
                StorageManager sm = c.getSystemService(StorageManager.class);
                for (StorageVolume v : sm.getStorageVolumes()) {
                    String vol = v.getMediaStoreVolumeName();
                    if (!v.isRemovable() || vol == null || !Environment.MEDIA_MOUNTED.equals(v.getState())) continue;
                    String name = v.getDescription(c);
                    labels.add("USB drive: " + name);
                    targets.add(text -> saveToVolume(c, vol, text) + " on " + name);
                }
            } else if (Build.VERSION.SDK_INT == 29) {
                for (String vol : MediaStore.getExternalVolumeNames(c)) {
                    if (MediaStore.VOLUME_EXTERNAL_PRIMARY.equals(vol)) continue;
                    labels.add("USB drive / SD card (" + vol + ")");
                    targets.add(text -> saveToVolume(c, vol, text) + " on " + vol);
                }
            } else {
                // Android 8-9: apps may write only their own folder on a removable drive.
                File[] dirs = c.getExternalFilesDirs(null);
                for (int i = 1; i < dirs.length; i++) {
                    File d = dirs[i];
                    if (d == null || !Environment.isExternalStorageRemovable(d)) continue;
                    labels.add("USB drive: " + d.getAbsolutePath());
                    targets.add(text -> {
                        //noinspection ResultOfMethodCallIgnored
                        d.mkdirs();
                        File f = new File(d, fileName());
                        try (FileOutputStream o = new FileOutputStream(f)) {
                            o.write(text.getBytes(StandardCharsets.UTF_8));
                        }
                        return f.getAbsolutePath();
                    });
                }
            }
        } catch (RuntimeException e) {
            KeyLog.line("Couldn't list USB drives: " + e.getMessage());
        }
    }

    private static String saveToVolume(Context c, String volume, String text) throws Exception {
        String name = fileName();
        ContentValues v = new ContentValues();
        v.put(MediaStore.MediaColumns.DISPLAY_NAME, name);
        v.put(MediaStore.MediaColumns.MIME_TYPE, "text/plain");
        v.put(MediaStore.MediaColumns.RELATIVE_PATH, Environment.DIRECTORY_DOWNLOADS);
        Uri uri = c.getContentResolver().insert(MediaStore.Downloads.getContentUri(volume), v);
        if (uri == null) throw new IllegalStateException("the drive didn't accept the file");
        try (OutputStream o = c.getContentResolver().openOutputStream(uri)) {
            if (o == null) throw new IllegalStateException("can't write to the drive");
            o.write(text.getBytes(StandardCharsets.UTF_8));
        }
        return "Download/" + name;
    }
}
