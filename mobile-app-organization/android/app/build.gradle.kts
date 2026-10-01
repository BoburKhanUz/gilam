import java.util.Properties

plugins {
    id("com.android.application")
    // The Flutter Gradle Plugin must be applied after the Android and Kotlin Gradle plugins.
    id("dev.flutter.flutter-gradle-plugin")
}

// Push (Phase 13, D1): android/app/google-services.json comes from the
// Firebase console at build time and is never committed. Without it the app
// builds and runs with push disabled (the in-app list still works).
if (file("google-services.json").exists()) {
    apply(plugin = "com.google.gms.google-services")
}

android {
    namespace = "uz.carpetplatform.carpet_organization"
    compileSdk = flutter.compileSdkVersion
    ndkVersion = flutter.ndkVersion

    compileOptions {
        sourceCompatibility = JavaVersion.VERSION_17
        targetCompatibility = JavaVersion.VERSION_17
    }

    defaultConfig {
        applicationId = "uz.carpetplatform.organization"
        // You can update the following values to match your application needs.
        // For more information, see: https://flutter.dev/to/review-gradle-config.
        minSdk = flutter.minSdkVersion
        targetSdk = flutter.targetSdkVersion
        // Uses the version code from pubspec.yaml. When using split APKs, 1000 * ABI_VERSION
        // is added automatically by Flutter. (https://developer.android.com/studio/build/configure-apk-splits#configure-APK-versions)
        // You can force using the value of versionCode by specifying the `-P force-version-code-ignoring-abi=true`
        // flag during build.
        versionCode = flutter.versionCode
        versionName = flutter.versionName
    }

    // Release signing comes from android/key.properties (never committed; docs/mobile/README.md).
    // Phase 15 (QF9): a release build without it fails — it is never signed with the debug key.
    val keyProperties = Properties().apply {
        val file = rootProject.file("key.properties")
        if (file.exists()) file.inputStream().use { load(it) }
    }
    val signingProblem = releaseSigningProblem(keyProperties) { file(it) }

    signingConfigs {
        if (signingProblem == null) {
            create("release") {
                storeFile = file(keyProperties.getProperty("storeFile"))
                storePassword = keyProperties.getProperty("storePassword")
                keyAlias = keyProperties.getProperty("keyAlias")
                keyPassword = keyProperties.getProperty("keyPassword")
            }
        }
    }

    buildTypes {
        release {
            signingConfig = signingConfigs.findByName("release")
        }
    }

    // Fail before anything is compiled when a release artifact is requested
    // without complete release signing; debug and profile builds are unaffected.
    gradle.taskGraph.whenReady {
        val releaseRequested = allTasks.any { task ->
            task.project == project && task.name in setOf("assembleRelease", "bundleRelease", "packageRelease", "packageReleaseBundle")
        }
        if (releaseRequested && signingProblem != null) {
            throw GradleException(
                "Release signing is not configured: $signingProblem. Create android/key.properties " +
                    "(storeFile, storePassword, keyAlias, keyPassword; see docs/mobile/README.md \"Release signing\"). " +
                    "Release builds are never signed with the debug key.",
            )
        }
    }
}

kotlin {
    compilerOptions {
        jvmTarget = org.jetbrains.kotlin.gradle.dsl.JvmTarget.JVM_17
    }
}

flutter {
    source = "../.."
}

/** Why release signing cannot be used, or null when android/key.properties is complete. */
fun releaseSigningProblem(properties: Properties, resolve: (String) -> File): String? {
    val missing = listOf("storeFile", "storePassword", "keyAlias", "keyPassword").filter { properties.getProperty(it).isNullOrBlank() }
    if (missing.isNotEmpty()) return "android/key.properties is missing or lacks ${missing.joinToString()}"
    val store = resolve(properties.getProperty("storeFile"))
    return if (store.isFile) null else "the keystore ${store.name} (storeFile) does not exist"
}
