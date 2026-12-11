import java.util.Properties

plugins {
    id("com.android.application")
    id("org.jetbrains.kotlin.android")
}

val mobileApiBaseUrl = providers.gradleProperty("apiBaseUrl")
    .orElse("http://10.0.2.2:8000/api/mobile")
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
        versionCode = 24
        versionName = "0.10.3"
        resValue("string", "app_name", mobileAppName.get())
        buildConfigField("String", "APP_DISPLAY_NAME", "\"${mobileAppName.get().replace("\"", "\\\"")}\"")
        buildConfigField("String", "API_BASE_URL", "\"${mobileApiBaseUrl.get()}\"")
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
        }
        release {
            manifestPlaceholders["cleartext"] = "false"
            buildConfigField("String", "DEMO_PASSWORD", "\"\"")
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

dependencies {
    implementation("androidx.core:core-ktx:1.15.0")
    implementation("com.google.zxing:core:3.5.3")
    testImplementation("junit:junit:4.13.2")
}
