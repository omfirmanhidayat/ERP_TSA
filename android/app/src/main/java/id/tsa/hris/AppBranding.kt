package id.tsa.hris

import android.content.Context
import android.graphics.Bitmap
import android.graphics.BitmapFactory
import org.json.JSONObject
import java.io.File

/**
 * Name and logo set by the superuser in the portal (Aplikasi mobile). Synced cleanly on app launch and resume so
 * changes take effect immediately without rebuilding the APK.
 */
object AppBranding {
    private const val STORE = "tsa-hris-branding"
    private const val DIR = "app-branding"
    private const val KEY_APP_NAME = "app_name"
    private const val KEY_COMPANY_NAME = "company_name"
    private const val KEY_LIGHT_VER = "logo_light_version"
    private const val KEY_DARK_VER = "logo_dark_version"
    private const val KEY_SERVER = "server"

    @Volatile
    private var syncing = false
    private var lightBitmap: Bitmap? = null
    private var darkBitmap: Bitmap? = null
    private var loaded = false

    fun appName(context: Context): String {
        val saved = prefs(context).getString(KEY_APP_NAME, null)?.trim()
        return if (!saved.isNullOrEmpty()) saved else BuildConfig.APP_DISPLAY_NAME
    }

    fun companyName(context: Context): String {
        val saved = prefs(context).getString(KEY_COMPANY_NAME, null)?.trim()
        return if (!saved.isNullOrEmpty()) saved else "PT. Tiga Sinergy Abadi"
    }

    fun logoBitmap(context: Context, onDark: Boolean): Bitmap? {
        ensureLoaded(context)
        return if (onDark) darkBitmap ?: lightBitmap else lightBitmap
    }

    fun sync(app: MainActivity, force: Boolean = false, onChanged: () -> Unit = {}) {
        if (syncing && !force) {
            return
        }
        syncing = true
        val appContext = app.applicationContext
        val server = app.session.server
        app.background({
            val store = prefs(appContext)
            val prevServer = store.getString(KEY_SERVER, null)
            if (prevServer != null && prevServer != server) {
                clearCache(appContext)
            }

            val payload = app.api.get("/branding").optJSONObject("data") ?: JSONObject()
            val nextAppName = payload.text(KEY_APP_NAME)?.trim()?.takeIf { it.isNotEmpty() }
            val nextCompany = payload.text(KEY_COMPANY_NAME)?.trim()?.takeIf { it.isNotEmpty() }
            val nextLightVer = payload.text(KEY_LIGHT_VER)?.trim()?.takeIf { it.isNotEmpty() }
            val nextDarkVer = payload.text(KEY_DARK_VER)?.trim()?.takeIf { it.isNotEmpty() }

            var changed = prevServer != server ||
                store.getString(KEY_APP_NAME, null) != nextAppName ||
                store.getString(KEY_COMPANY_NAME, null) != nextCompany

            val dir = File(appContext.filesDir, DIR).apply { mkdirs() }
            val lightChanged = syncVariant(app, dir, "logo_light", "/branding/logo/light", store.getString(KEY_LIGHT_VER, null), nextLightVer)
            val darkChanged = syncVariant(app, dir, "logo_dark", "/branding/logo/dark", store.getString(KEY_DARK_VER, null), nextDarkVer)

            store.edit()
                .putString(KEY_SERVER, server)
                .putString(KEY_APP_NAME, nextAppName)
                .putString(KEY_COMPANY_NAME, nextCompany)
                .putString(KEY_LIGHT_VER, nextLightVer)
                .putString(KEY_DARK_VER, nextDarkVer)
                .apply()

            if (lightChanged || darkChanged || !loaded) {
                lightBitmap = decode(File(dir, "logo_light"))
                darkBitmap = decode(File(dir, "logo_dark"))
                loaded = true
                changed = true
            }
            changed
        }) { result ->
            syncing = false
            if (result.getOrDefault(false)) {
                onChanged()
            }
        }
    }

    private fun syncVariant(
        app: MainActivity,
        dir: File,
        fileName: String,
        endpoint: String,
        prevVer: String?,
        nextVer: String?,
    ): Boolean {
        val target = File(dir, fileName)
        if (nextVer == null) {
            return if (target.exists()) target.delete() else prevVer != null
        }
        if (prevVer == nextVer && target.isFile && target.length() > 0L) {
            return false
        }
        return try {
            val (downloaded, _) = app.api.download(endpoint, File(app.cacheDir, "branding-tmp"), fileName)
            downloaded.copyTo(target, overwrite = true)
            downloaded.delete()
            true
        } catch (missing: ApiException) {
            if (missing.status == 404 && target.exists()) {
                target.delete()
                true
            } else {
                false
            }
        }
    }

    private fun clearCache(context: Context) {
        prefs(context).edit().clear().apply()
        File(context.filesDir, DIR).deleteRecursively()
        lightBitmap = null
        darkBitmap = null
        loaded = false
    }

    private fun ensureLoaded(context: Context) {
        if (loaded) {
            return
        }
        val dir = File(context.filesDir, DIR)
        lightBitmap = decode(File(dir, "logo_light"))
        darkBitmap = decode(File(dir, "logo_dark"))
        loaded = true
    }

    private fun decode(file: File): Bitmap? {
        if (!file.isFile) {
            return null
        }
        val bounds = BitmapFactory.Options().apply { inJustDecodeBounds = true }
        BitmapFactory.decodeFile(file.path, bounds)
        if (bounds.outWidth <= 0 || bounds.outHeight <= 0) {
            return null
        }
        var sample = 1
        while (maxOf(bounds.outWidth, bounds.outHeight) / (sample * 2) >= 512) {
            sample *= 2
        }
        return BitmapFactory.decodeFile(file.path, BitmapFactory.Options().apply { inSampleSize = sample })
    }

    private fun prefs(context: Context) = context.getSharedPreferences(STORE, Context.MODE_PRIVATE)
}
