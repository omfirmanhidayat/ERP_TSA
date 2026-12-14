import java.util.Properties

plugins {
    id("com.android.application")
    id("org.jetbrains.kotlin.android")
}

// -PapiBaseUrl overrides both. Without it, debug talks to this computer from the emulator
// and release talks to the production server, so a release can never ship pointing at 10.0.2.2.
val mobileApiBaseUrl = providers.gradleProperty("apiBaseUrl")
val debugApiBaseUrl = mobileApiBaseUrl.orElse("http://10.0.2.2:8000/api/mobile")
val releaseApiBaseUrl = mobileApiBaseUrl.orElse("https://trivohub.tigasinergyabadi.net/api/mobile")
val mobileAppName = providers.gradleProperty("appName")
    .orElse("trivo")

val keystorePropertiesFile = rootProject.file("keystore.properties")
val keystoreProperties = Properties()
if (keystorePropertiesFile.exists()) {
    keystorePropertiesFile.inputStream().use { keystoreProperties.load(it) }
}

android {
    namespace = "id.tsa.hris"
    compileSdk = 35

    defaultConfig {
        applicationId = "id.tsa.hris"
        minSdk = 26
        targetSdk = 35
        versionCode = 31
        versionName = "0.10.10"
        resValue("string", "app_name", mobileAppName.get())
        buildConfigField("String", "APP_DISPLAY_NAME", "\"${mobileAppName.get().replace("\"", "\\\"")}\"")
    }
    signingConfigs {
        if (keystorePropertiesFile.exists()) {
            create("release") {
                storeFile = rootProject.file(keystoreProperties.getProperty("storeFile"))
                storePassword = keystoreProperties.getProperty("storePassword")
                keyAlias = keystoreProperties.getProperty("keyAlias")
                keyPassword = keystoreProperties.getProperty("keyPassword")
            }
        }
    }
    buildTypes {
        debug {
            // Plain HTTP and the demo accounts exist only in the test build.
            manifestPlaceholders["cleartext"] = "true"
            buildConfigField("String", "DEMO_PASSWORD", "\"LocalDemo!2026\"")
            buildConfigField("String", "API_BASE_URL", "\"${debugApiBaseUrl.get()}\"")
        }
        release {
            manifestPlaceholders["cleartext"] = "false"
            buildConfigField("String", "DEMO_PASSWORD", "\"\"")
            buildConfigField("String", "API_BASE_URL", "\"${releaseApiBaseUrl.get()}\"")
            if (keystorePropertiesFile.exists()) {
                signingConfig = signingConfigs.getByName("release")
            }
        }
    }
    compileOptions {
        sourceCompatibility = JavaVersion.VERSION_17
        targetCompatibility = JavaVersion.VERSION_17
    }
    buildFeatures { buildConfig = true }
}

kotlin { compilerOptions { jvmTarget.set(org.jetbrains.kotlin.gradle.dsl.JvmTarget.JVM_17) } }

// A release refuses plain HTTP, so an http:// address would build an app that never reaches the server.
tasks.matching { it.name == "preReleaseBuild" }.configureEach {
    val releaseUrl = releaseApiBaseUrl
    doFirst {
        val url = releaseUrl.get()
        if (!url.startsWith("https://")) {
            throw GradleException("Release apiBaseUrl must use https://, got $url")
        }
    }
}

dependencies {
    implementation("androidx.core:core-ktx:1.15.0")
    implementation("com.google.zxing:core:3.5.3")
    testImplementation("junit:junit:4.13.2")
}
