plugins {
    id("com.android.application")
}

android {
    namespace = "bd.com.aunprojector.remotetest"
    compileSdk = 36

    defaultConfig {
        applicationId = "bd.com.aunprojector.remotetest"
        minSdk = 26
        targetSdk = 35
        // Bump on EVERY rebuild so there is never doubt which test build is on a phone.
        versionCode = 28
        versionName = "1.0.4"
    }

    compileOptions {
        sourceCompatibility = JavaVersion.VERSION_17
        targetCompatibility = JavaVersion.VERSION_17
    }
}

dependencies {
    implementation(project(":remote"))
}
