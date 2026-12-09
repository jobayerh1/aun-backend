pluginManagement {
    repositories {
        google()
        mavenCentral()
        gradlePluginPortal()
    }
}

dependencyResolutionManagement {
    repositories {
        google()
        mavenCentral()
    }
}

rootProject.name = "aun-remote-test"
include(":app")
// The remote itself, as a library: this is what goes into AUN Care.
include(":remote")
