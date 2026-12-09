// AUN Remote: phone-as-remote for AUN projectors (Bluetooth HID keyboard + mouse + media keys).
// A self-contained Android library so it can go into AUN Care unchanged:
//  - plain Java, no AndroidX / Kotlin / third-party dependencies
//  - every resource is prefixed remote_ (no clashes with the host app)
//  - declares its own permissions, service and activity; the host only starts RemoteActivity
// See REMOTE-INTEGRATION.md in the project root.
plugins {
    id("com.android.library")
}

android {
    namespace = "bd.com.aunprojector.remote"
    compileSdk = 36

    defaultConfig {
        // Same floor as AUN Care (Flutter default). The remote itself runs on Android 8+;
        // RemoteActivity.isSupported() says whether to show the entry point.
        minSdk = 24
        consumerProguardFiles("consumer-rules.pro")
    }

    compileOptions {
        sourceCompatibility = JavaVersion.VERSION_17
        targetCompatibility = JavaVersion.VERSION_17
    }
}
