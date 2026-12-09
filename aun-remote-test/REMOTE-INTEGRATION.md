# AUN Remote → AUN Care: how it goes in

> ✅ **Done in AUN Care 2.8.0 (2026-12-06)** — see `aun-app-HANDOFF.md`. This folder's `remote/`
> stays the MASTER copy; after editing it, mirror it into AUN Care:
> `robocopy remote C:\dev\aun-app\android\aun_remote /MIR /XD build`

The remote is now an Android **library module**, `remote/` (namespace `bd.com.aunprojector.remote`).
The test app (`app/`) is only a wrapper: an icon plus a launcher entry. AUN Care will include the
same module, unchanged.

## What the module brings by itself

- **Screens and code.** `RemoteActivity` (the whole remote), `KeepAliveService` (keeps the link
  alive while the phone is locked), and the BLE and classic Bluetooth HID links.
  - Plain Java.
  - No AndroidX, Kotlin or third-party libraries.
- **Resources.** Every resource is prefixed `remote_`, and the styles are `RemoteTheme` /
  `RemoteDialog`. No launcher icon. Nothing can clash with AUN Care's resources.
- **Settings and storage.** It keeps its own settings file, `aun_remote`. Test builds 0.6.x and
  older used `remote`; that file is moved over once.
  - Notification channel: `aun_remote_connection`.
  - Notification id: `0x41554E52`.
- **Manifest entries,** merged in automatically:
  - Bluetooth permissions. Android asks for "Nearby devices" only when the remote opens.
  - Foreground service permissions (type `connectedDevice`).
  - `POST_NOTIFICATIONS`.
  - A `<queries>` entry for Google Home.
- **Device requirements.** Bluetooth, Bluetooth LE and portrait screen are all declared
  **not required**. AUN Care's Play Store reach does not change.
- **Supported phones.** `minSdk 24`, the same as AUN Care. The remote itself needs Android 8+
  with Bluetooth LE; `RemoteActivity.isSupported(context)` answers that.
- **R8.** `consumer-rules.pro` keeps the module whole if AUN Care ever turns R8 shrinking on.
  Today `shrink=false`.

## Steps (in `C:\dev\aun-app`)

1. Copy `aun-remote-test\remote\` to `C:\dev\aun-app\android\aun_remote\`. Delete its `build\`
   folder if one came along.

2. In `android/settings.gradle.kts`, after `include(":app")`:
   ```kotlin
   include(":aun_remote")
   ```
   No plugin line is needed. `com.android.library` comes from the same Android Gradle Plugin
   (9.0.1) the app already loads, as every Flutter plugin module does.

3. In `android/app/build.gradle.kts`:
   ```kotlin
   dependencies {
       implementation(project(":aun_remote"))
   }
   ```

4. In `android/app/src/main/kotlin/.../MainActivity.kt`, add a channel:
   ```kotlin
   import bd.com.aunprojector.remote.RemoteActivity
   import io.flutter.plugin.common.MethodChannel

   override fun configureFlutterEngine(flutterEngine: FlutterEngine) {
       super.configureFlutterEngine(flutterEngine)
       MethodChannel(flutterEngine.dartExecutor.binaryMessenger, "aun/remote")
           .setMethodCallHandler { call, result ->
               when (call.method) {
                   "isSupported" -> result.success(RemoteActivity.isSupported(this))
                   // model: "A32 Pro", "U002 Pro", "A004 Pro", "A005", "A45 Pro", "U001 Pro", "U001" or null (Google TV models open the Google Home screen)
                   "open" -> { RemoteActivity.open(this, call.argument<String>("model")); result.success(null) }
                   else -> result.notImplemented()
               }
           }
   }
   ```
   If `MainActivity.kt` already overrides `configureFlutterEngine`, add only the channel block.

5. In Dart, for example a "Remote" button on each registered projector's card:
   ```dart
   const _remote = MethodChannel('aun/remote');
   final canRemote = await _remote.invokeMethod<bool>('isSupported') ?? false;  // hide the button if false
   await _remote.invokeMethod('open', {'model': projector.modelName});           // e.g. "A32 Pro"
   ```
   With a model, the remote connects to that projector if it is already paired. If it isn't,
   the remote goes straight to that model's pairing steps.

   The model must be spelled exactly as in `RemoteActivity.MODELS`. Map AUN Care's model names to
   these. An unknown name just opens the remote normally.

6. Bump AUN Care's version (as always). Build with `build-aun-app.cmd`.

## Play Console, before release

- **Foreground service declaration.** Type `connectedDevice`. Play asks what it is for and wants
  a short video: "keeps the phone connected to the customer's projector as its remote while the
  phone is locked".
- **Data safety.** No new data collected or shared. The remote talks only to the projector over
  Bluetooth, and its connection log stays on the phone.
- **Privacy policy.** Add one line saying the Bluetooth permission is used only to act as a remote
  for the customer's AUN projector.
- **Listing.** "Phone remote for AUN projectors" is worth a mention in the description and a
  screenshot.

## Keeping it in step

- The remote has its own version, `Remote.VERSION` (shown at the bottom of its menu and in its
  log). Bump it with every change to the module.
- Bump the test app's `versionCode` / `versionName` on every test build, as before.
- Develop and test here in `aun-remote-test`. Copy `remote/` into AUN Care only when a version is
  ready.
