plugins {
    id("com.android.application")
}

android {
    namespace = "bd.com.aunprojector.keyinspector"
    compileSdk = 36

    defaultConfig {
        applicationId = "bd.com.aunprojector.keyinspector"
        minSdk = 26
        // 34, not 35: Android 15 would force edge-to-edge drawing, which a projector doesn't need.
        targetSdk = 34
        // Bump on EVERY rebuild.
        versionCode = 4
        versionName = "0.4.0"
    }

    compileOptions {
        sourceCompatibility = JavaVersion.VERSION_17
        targetCompatibility = JavaVersion.VERSION_17
    }
}
