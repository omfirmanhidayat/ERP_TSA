package id.tsa.hris

import android.Manifest
import android.annotation.SuppressLint
import android.app.Activity
import android.content.ActivityNotFoundException
import android.content.Context
import android.content.Intent
import android.content.pm.PackageManager
import android.graphics.Bitmap
import android.graphics.BitmapFactory
import android.graphics.Matrix
import android.location.Location
import android.location.LocationListener
import android.location.LocationManager
import android.media.ExifInterface
import android.net.Uri
import android.os.Bundle
import android.os.SystemClock
import android.provider.MediaStore
import android.provider.OpenableColumns
import androidx.core.content.FileProvider
import java.io.ByteArrayOutputStream
import java.io.File

/** Follows the phone's position while a screen needs it. */
class Position(private val context: Context, private val changed: () -> Unit) : LocationListener {
    private val manager = context.getSystemService(LocationManager::class.java)

    private var last: Location? = null

    /** The best recent position, or null when there is none from the last two minutes. */
    val current: Location?
        get() = last?.takeIf { SystemClock.elapsedRealtimeNanos() - it.elapsedRealtimeNanos < 120_000_000_000 }

    val allowed: Boolean
        get() = context.checkSelfPermission(Manifest.permission.ACCESS_FINE_LOCATION) == PackageManager.PERMISSION_GRANTED

    val switchedOn: Boolean
        get() = manager.isProviderEnabled(LocationManager.GPS_PROVIDER) || manager.isProviderEnabled(LocationManager.NETWORK_PROVIDER)

    @SuppressLint("MissingPermission")
    fun start() {
        stop()
        if (!allowed) {
            return
        }
        listOf(LocationManager.GPS_PROVIDER, LocationManager.NETWORK_PROVIDER).filter { it in manager.allProviders }.forEach { provider ->
            manager.getLastKnownLocation(provider)?.let { consider(it) }
            manager.requestLocationUpdates(provider, 3_000, 0f, this)
        }
    }

    fun stop() = manager.removeUpdates(this)

    override fun onLocationChanged(location: Location) {
        consider(location)
        changed()
    }

    override fun onProviderEnabled(provider: String) = changed()

    override fun onProviderDisabled(provider: String) = changed()

    @Deprecated("Called by Android 9 and older")
    override fun onStatusChanged(provider: String?, status: Int, extras: Bundle?) = Unit

    private fun consider(location: Location) {
        val old = last
        val newer = old == null || location.elapsedRealtimeNanos - old.elapsedRealtimeNanos > 15_000_000_000
        if (newer || location.accuracy <= old!!.accuracy) {
            last = location
        }
    }
}

/** Photos from the camera app and files from the phone, made small enough to send. */
class Files(private val app: MainActivity) {
    private var waiting: ((Result<Upload>) -> Unit)? = null

    /** The camera app can push this app out of memory, so the photo's place is kept in the saved state. */
    private var photo: String? = null

    /** What to do with a photo that comes back after a restart. */
    var orphan: ((Result<Upload>) -> Unit)? = null

    fun photograph(selfie: Boolean = false, done: (Result<Upload>) -> Unit) {
        val directory = File(app.cacheDir, "photos").apply { mkdirs() }
        directory.listFiles()?.forEach { it.delete() }
        val file = File(directory, "foto-${System.currentTimeMillis()}.jpg")
        val camera = Intent(MediaStore.ACTION_IMAGE_CAPTURE)
            .putExtra(MediaStore.EXTRA_OUTPUT, FileProvider.getUriForFile(app, AUTHORITY, file))
            .addFlags(Intent.FLAG_GRANT_READ_URI_PERMISSION or Intent.FLAG_GRANT_WRITE_URI_PERMISSION)
        if (selfie) {
            camera.putExtra("android.intent.extras.CAMERA_FACING", 1).putExtra("android.intent.extra.USE_FRONT_CAMERA", true)
        }
        photo = file.path
        launch(camera, CAMERA, "Aplikasi kamera tidak ditemukan di ponsel ini.", done)
    }

    fun pick(done: (Result<Upload>) -> Unit) {
        val picker = Intent(Intent.ACTION_OPEN_DOCUMENT).addCategory(Intent.CATEGORY_OPENABLE).setType("*/*")
            .putExtra(Intent.EXTRA_MIME_TYPES, arrayOf("image/*", "application/pdf"))
        launch(picker, PICKER, "Pemilih berkas tidak ditemukan di ponsel ini.", done)
    }

    fun pickImage(done: (Result<Upload>) -> Unit) {
        val picker = Intent(Intent.ACTION_OPEN_DOCUMENT).addCategory(Intent.CATEGORY_OPENABLE).setType("image/*")
        launch(picker, IMAGE_PICKER, "Pemilih foto tidak ditemukan di ponsel ini.", done)
    }

    fun onResult(request: Int, result: Int, data: Intent?) {
        if (request != CAMERA && request != PICKER && request != IMAGE_PICKER) {
            return
        }
        val done = waiting ?: orphan.takeIf { request == CAMERA }
        waiting = null
        if (result != Activity.RESULT_OK || done == null) {
            return
        }
        val path = photo
        val uri = data?.data
        app.background({
            when (request) {
                CAMERA -> fromCamera(path)
                IMAGE_PICKER -> fromImagePicker(uri)
                else -> fromPicker(uri)
            }
        }) { done(it) }
    }

    fun save(state: Bundle) = state.putString("photo", photo)

    fun restore(state: Bundle?) {
        photo = state?.getString("photo")
    }

    /** Show a downloaded file in another app. */
    fun show(file: File, mime: String) {
        val view = Intent(Intent.ACTION_VIEW).setDataAndType(FileProvider.getUriForFile(app, AUTHORITY, file), mime)
            .addFlags(Intent.FLAG_GRANT_READ_URI_PERMISSION)
        try {
            app.startActivity(view)
        } catch (_: ActivityNotFoundException) {
            app.toast("Tidak ada aplikasi untuk membuka berkas ini.")
        }
    }

    private fun launch(intent: Intent, request: Int, missing: String, done: (Result<Upload>) -> Unit) {
        waiting = done
        try {
            @Suppress("DEPRECATION")
            app.startActivityForResult(intent, request)
        } catch (_: ActivityNotFoundException) {
            waiting = null
            done(Result.failure(ApiException(missing)))
        }
    }

    private fun fromCamera(path: String?): Upload {
        val bytes = path?.let { File(it) }?.takeIf { it.length() > 0 }?.readBytes() ?: throw ApiException("Foto tidak tersimpan. Coba ambil lagi.")
        return Upload("photo", "foto.jpg", "image/jpeg", shrink(bytes) ?: throw ApiException("Foto tidak bisa dibaca. Coba ambil lagi."))
    }

    private fun fromPicker(uri: Uri?): Upload {
        val source = uri ?: throw ApiException("Berkas tidak bisa dibuka.")
        var name = "lampiran"
        app.contentResolver.query(source, arrayOf(OpenableColumns.DISPLAY_NAME, OpenableColumns.SIZE), null, null, null)?.use {
            if (it.moveToFirst()) {
                name = it.getString(0) ?: name
                if (!it.isNull(1) && it.getLong(1) > 40_000_000) {
                    throw ApiException("Berkas terlalu besar. Paling besar 10 MB.")
                }
            }
        }
        val bytes = app.contentResolver.openInputStream(source)?.use { it.readBytes() } ?: throw ApiException("Berkas tidak bisa dibuka.")
        if (app.contentResolver.getType(source) == "application/pdf") {
            if (bytes.size > MAX_BYTES) {
                throw ApiException("Berkas terlalu besar. Paling besar 10 MB.")
            }
            return Upload("attachment", name, "application/pdf", bytes)
        }
        val image = shrink(bytes) ?: throw ApiException("Pilih foto atau PDF.")
        return Upload("attachment", name.substringBeforeLast('.') + ".jpg", "image/jpeg", image)
    }

    private fun fromImagePicker(uri: Uri?): Upload {
        val source = uri ?: throw ApiException("Foto tidak bisa dibuka.")
        val bytes = app.contentResolver.openInputStream(source)?.use { it.readBytes() } ?: throw ApiException("Foto tidak bisa dibuka.")
        val image = shrink(bytes) ?: throw ApiException("Pilih berkas gambar JPG, PNG, atau WEBP.")
        return Upload("photo", "foto-profil.jpg", "image/jpeg", image)
    }

    /** Upright JPEG of at most [LONGEST_SIDE] pixels. */
    private fun shrink(bytes: ByteArray): ByteArray? {
        val size = BitmapFactory.Options().apply { inJustDecodeBounds = true }
        BitmapFactory.decodeByteArray(bytes, 0, bytes.size, size)
        val longest = maxOf(size.outWidth, size.outHeight)
        if (longest <= 0) {
            return null
        }
        var sample = 1
        while (longest / (sample * 2) >= LONGEST_SIDE) {
            sample *= 2
        }
        val rough = BitmapFactory.decodeByteArray(bytes, 0, bytes.size, BitmapFactory.Options().apply { inSampleSize = sample }) ?: return null
        val scale = minOf(1f, LONGEST_SIDE.toFloat() / maxOf(rough.width, rough.height))
        val turn = when (ExifInterface(bytes.inputStream()).getAttributeInt(ExifInterface.TAG_ORIENTATION, ExifInterface.ORIENTATION_NORMAL)) {
            ExifInterface.ORIENTATION_ROTATE_90 -> 90f
            ExifInterface.ORIENTATION_ROTATE_180 -> 180f
            ExifInterface.ORIENTATION_ROTATE_270 -> 270f
            else -> 0f
        }
        val matrix = Matrix().apply {
            postScale(scale, scale)
            postRotate(turn)
        }
        val image = Bitmap.createBitmap(rough, 0, 0, rough.width, rough.height, matrix, true)
        return ByteArrayOutputStream().also { image.compress(Bitmap.CompressFormat.JPEG, 85, it) }.toByteArray()
    }

    private companion object {
        const val AUTHORITY = "id.tsa.hris.files"
        const val CAMERA = 71
        const val PICKER = 72
        const val IMAGE_PICKER = 73
        const val LONGEST_SIDE = 1600
        const val MAX_BYTES = 10 * 1024 * 1024
    }
}
