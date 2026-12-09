package bd.com.aunprojector.remote;

import android.app.Notification;
import android.app.NotificationChannel;
import android.app.NotificationManager;
import android.app.PendingIntent;
import android.app.Service;
import android.content.Context;
import android.content.Intent;
import android.content.pm.ServiceInfo;
import android.os.Build;
import android.os.IBinder;

/**
 * Android withdraws an app's Bluetooth-keyboard role as soon as the app leaves the screen
 * (seen in the 0.2.0 log: "Keyboard unregistered" on every lock). An app with a running
 * foreground service counts as in use, so the keyboard stays registered and connected
 * while the phone is locked. The ongoing notification also gives the user a Stop button.
 */
@android.annotation.TargetApi(26)
public class KeepAliveService extends Service {

    // Own channel and id, so they can't collide with the host app's (AUN Care) notifications.
    private static final String CHANNEL = "aun_remote_connection";
    private static final int NOTIFICATION_ID = 0x41554E52; // "AUNR"
    private static final String ACTION_STOP = "bd.com.aunprojector.remote.STOP";

    private static boolean running;
    /**
     * Whether the remote still wants the service. Disconnect right after Connect used to leave a
     * "Connecting..." notification forever: stop() came before the service had started, saw
     * running == false and did nothing. Now the service checks this flag once it is up.
     */
    private static boolean wanted;

    /** Returns false if Android refused (starting from the background is restricted on 12+). */
    static boolean start(Context c) {
        wanted = true;
        if (running) return true;
        Intent i = new Intent(c, KeepAliveService.class);
        try {
            if (Build.VERSION.SDK_INT >= 26) c.startForegroundService(i);
            else c.startService(i);
            return true;
        } catch (IllegalStateException | SecurityException e) {
            return false;
        }
    }

    static void stop(Context c) {
        wanted = false;
        if (running) c.stopService(new Intent(c, KeepAliveService.class));
    }

    /** Refreshes the notification text without restarting the service. */
    static void update(Context c, String text) {
        if (!running) return;
        NotificationManager nm = c.getSystemService(NotificationManager.class);
        if (nm != null) nm.notify(NOTIFICATION_ID, build(c, text));
    }

    @Override
    public int onStartCommand(Intent intent, int flags, int startId) {
        Texts.load(this);
        Notification n = build(this, Texts.t("Connecting\u2026"));
        try {
            if (Build.VERSION.SDK_INT >= 29) {
                startForeground(NOTIFICATION_ID, n, ServiceInfo.FOREGROUND_SERVICE_TYPE_CONNECTED_DEVICE);
            } else {
                startForeground(NOTIFICATION_ID, n);
            }
        } catch (RuntimeException e) {
            // Android 14+: a "connected device" service needs the Nearby devices permission at
            // this moment (revoked in Settings while the remote was running), or Android 12+
            // refused a start from the background. Never crash the app over it: stop quietly.
            wanted = false;
            Remote.get(this).onLog("Background service refused: " + e.getClass().getSimpleName());
            stopSelf();
            return START_NOT_STICKY;
        }
        running = true;
        if (intent != null && ACTION_STOP.equals(intent.getAction())) {
            Remote.get(this).stopAll();
            stopSelf();
        } else if (!wanted) {
            stopSelf(); // stopped while we were still starting
        }
        return START_NOT_STICKY;
    }

    @Override
    public void onDestroy() {
        running = false;
        super.onDestroy();
    }

    @Override
    public IBinder onBind(Intent intent) { return null; }

    private static Notification build(Context c, String text) {
        NotificationManager nm = c.getSystemService(NotificationManager.class);
        if (Build.VERSION.SDK_INT >= 26 && nm != null && nm.getNotificationChannel(CHANNEL) == null) {
            NotificationChannel ch = new NotificationChannel(CHANNEL, Texts.t("Remote connection"),
                    NotificationManager.IMPORTANCE_LOW);
            ch.setShowBadge(false);
            nm.createNotificationChannel(ch);
        }
        // Reopens the remote for the SAME projector (in AUN Care: never the standalone model list).
        Intent openIntent = new Intent(c, RemoteActivity.class).addFlags(Intent.FLAG_ACTIVITY_SINGLE_TOP);
        Host host = Host.last(c);
        if (host != null && Remote.get(c).hostKey() != null) host.put(openIntent);
        PendingIntent open = PendingIntent.getActivity(c, NOTIFICATION_ID, openIntent,
                PendingIntent.FLAG_IMMUTABLE | PendingIntent.FLAG_UPDATE_CURRENT);
        PendingIntent stop = PendingIntent.getService(c, NOTIFICATION_ID + 1,
                new Intent(c, KeepAliveService.class).setAction(ACTION_STOP),
                PendingIntent.FLAG_IMMUTABLE);
        Notification.Builder b = Build.VERSION.SDK_INT >= 26
                ? new Notification.Builder(c, CHANNEL) : new Notification.Builder(c);
        return b.setSmallIcon(R.drawable.remote_ic_stat_remote)
                .setColor(0xFF0188FE) // AUN blue (the brand colour, as AUN Care's own notifications)
                .setContentTitle(Texts.t("AUN Remote"))
                .setContentText(text)
                .setOngoing(true)
                .setContentIntent(open)
                .addAction(new Notification.Action.Builder(null, Texts.t("Stop"), stop).build())
                .build();
    }
}
