package id.tsa.hris

import android.app.AlertDialog
import android.content.Intent
import android.net.Uri
import android.os.Build
import android.provider.Settings
import androidx.core.content.FileProvider
import java.io.File

/**
 * Updates published in the superuser portal (Aplikasi mobile). The newest APK is downloaded with the account's token
 * and handed to the system installer, which puts it over the installed app: data and sign-in stay because the package
 * and signing key are the same. The app also asks once per version when it finds a newer release on start.
 */
object AppUpdate {
    const val TARGET = "app_update"

    private var busy = false

    /** Download the published release and open the installer. */
    fun install(app: MainActivity) {
        if (busy) {
            return
        }
        if (Build.VERSION.SDK_INT >= 26 && !app.packageManager.canRequestPackageInstalls()) {
            AlertDialog.Builder(app)
                .setTitle("Izinkan pemasangan pembaruan")
                .setMessage("Agar pembaruan bisa dipasang, izinkan aplikasi ini memasang aplikasi. Setelah itu kembali ke sini dan ketuk Perbarui lagi.")
                .setNegativeButton("Batal", null)
                .setPositiveButton("Buka pengaturan") { _, _ ->
                    runCatching { app.startActivity(Intent(Settings.ACTION_MANAGE_UNKNOWN_APP_SOURCES, Uri.parse("package:${app.packageName}"))) }
                }
                .show()
            return
        }
        busy = true
        app.toast("Mengunduh pembaruan…")
        val directory = File(app.cacheDir, "updates")
        app.background({
            directory.listFiles()?.forEach { it.delete() }
            app.api.download("/app-update/download", directory, "pembaruan").first
        }) { result ->
            busy = false
            result.onSuccess { file -> openInstaller(app, file) }
                .onFailure { app.toast(it.message ?: "Pembaruan gagal diunduh. Coba lagi.") }
        }
    }

    /** Offer the newest release once when it is newer than this app. */
    fun check(app: MainActivity) {
        app.background({ app.api.get("/app-update").optJSONObject("data") }) { result ->
            val data = result.getOrNull() ?: return@background
            val version = if (data.isNull("version")) "" else data.optString("version")
            if (version.isBlank() || !isNewer(version, BuildConfig.VERSION_NAME) || app.session.offeredUpdate == version) {
                return@background
            }
            app.session.offeredUpdate = version
            val notes = if (data.isNull("notes")) "" else data.optString("notes")
            AlertDialog.Builder(app)
                .setTitle("Versi $version tersedia")
                .setMessage(listOf(notes, "Versi di HP ini ${BuildConfig.VERSION_NAME}. Pembaruan dipasang di atas aplikasi lama; akun dan data tetap.").filter { it.isNotBlank() }.joinToString("\n\n"))
                .setNegativeButton("Nanti", null)
                .setPositiveButton("Perbarui") { _, _ -> install(app) }
                .show()
        }
    }

    /** 0.10.0 is newer than 0.9.3; parts that are not numbers count as 0. */
    fun isNewer(candidate: String, installed: String): Boolean {
        val a = candidate.split('.', '-', ' ').map { it.toIntOrNull() ?: 0 }
        val b = installed.split('.', '-', ' ').map { it.toIntOrNull() ?: 0 }
        for (index in 0 until maxOf(a.size, b.size)) {
            val difference = a.getOrElse(index) { 0 } - b.getOrElse(index) { 0 }
            if (difference != 0) {
                return difference > 0
            }
        }
        return false
    }

    private fun openInstaller(app: MainActivity, file: File) {
        val uri = FileProvider.getUriForFile(app, "id.tsa.hris.files", file)
        val intent = Intent(Intent.ACTION_VIEW)
            .setDataAndType(uri, "application/vnd.android.package-archive")
            .addFlags(Intent.FLAG_GRANT_READ_URI_PERMISSION or Intent.FLAG_ACTIVITY_NEW_TASK)
        runCatching { app.startActivity(intent) }.onFailure { app.toast("Penginstal Android tidak bisa dibuka di HP ini.") }
    }
}
