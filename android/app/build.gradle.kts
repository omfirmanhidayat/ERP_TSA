plugins {
    id("com.android.application")
    id("org.jetbrains.kotlin.android")
}

val mobileApiBaseUrl = providers.gradleProperty("apiBaseUrl")
    .orElse("http://10.0.2.2:8000/api/mobile")

android {
    namespace = "id.tsa.hris"
    compileSdk = 35

    defaultConfig {
        applicationId = "id.tsa.hris"
        minSdk = 26
        targetSdk = 35
        versionCode = 10
        versionName = "0.8.0"
        buildConfigField("String", "API_BASE_URL", "\"${mobileApiBaseUrl.get()}\"")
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
}
