plugins {
    id("com.android.application") version "9.0.1" apply false
    // Not applied (the app is plain Java). Declared only so Gradle uses the Kotlin plugin
    // version already cached by the AUN Care build (AGP 9 asks for 2.2.10), letting this
    // project build offline.
    id("org.jetbrains.kotlin.android") version "2.3.20" apply false
}
