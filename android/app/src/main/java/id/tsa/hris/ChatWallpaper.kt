package id.tsa.hris

import android.graphics.Bitmap
import android.graphics.BitmapFactory
import android.graphics.Canvas
import android.graphics.ColorFilter
import android.graphics.Matrix
import android.graphics.Paint
import android.graphics.PixelFormat
import android.graphics.drawable.ColorDrawable
import android.graphics.drawable.Drawable
import android.view.View
import java.io.File

/**
 * The picture behind chat messages, chosen by the superuser in the portal (Latar chat, phone version). It is fetched
 * once per app launch and kept on disk, so the next launch shows the last picture at once while a fresh copy loads.
 * When the portal chooses no picture the plain chat colour stays.
 */
object ChatWallpaper {
    private const val NAME = "chat-wallpaper"

    private var picture: Bitmap? = null
    private var checked = false

    fun into(app: MainActivity, view: View) {
        val shown = picture ?: stored(app)?.also { picture = it }
        show(app, view, shown)
        if (checked) {
            return
        }
        checked = true
        app.background({ fetch(app) }) { result ->
            result.onSuccess { fresh ->
                picture = fresh
                show(app, view, fresh)
            }.onFailure {
                checked = false
            }
        }
    }

    private fun show(app: MainActivity, view: View, bitmap: Bitmap?) {
        view.background = bitmap?.let { CoverDrawable(it, app.getColor(R.color.wa_bg)) } ?: ColorDrawable(app.getColor(R.color.wa_bg))
    }

    /** The newest picture, or null when the portal chose none. Network failures keep the stored copy. */
    private fun fetch(app: MainActivity): Bitmap? {
        val directory = File(app.filesDir, NAME)
        return try {
            val (file, _) = app.api.download("/chat-background", File(app.cacheDir, NAME), "download")
            directory.deleteRecursively()
            directory.mkdirs()
            val kept = File(directory, "picture")
            file.copyTo(kept, overwrite = true)
            file.delete()
            decode(app, kept)
        } catch (missing: ApiException) {
            if (missing.status != 404) {
                throw missing
            }
            directory.deleteRecursively()
            null
        }
    }

    private fun stored(app: MainActivity): Bitmap? = File(File(app.filesDir, NAME), "picture").takeIf { it.isFile }?.let { decode(app, it) }

    /** Decoded no larger than about twice the screen, so a 4K upload does not fill the memory. */
    private fun decode(app: MainActivity, file: File): Bitmap? {
        val bounds = BitmapFactory.Options().apply { inJustDecodeBounds = true }
        BitmapFactory.decodeFile(file.path, bounds)
        if (bounds.outWidth <= 0 || bounds.outHeight <= 0) {
            return null
        }
        val screen = app.resources.displayMetrics
        val target = maxOf(screen.widthPixels, screen.heightPixels)
        var sample = 1
        while (maxOf(bounds.outWidth, bounds.outHeight) / (sample * 2) >= target) {
            sample *= 2
        }

        return BitmapFactory.decodeFile(file.path, BitmapFactory.Options().apply { inSampleSize = sample })
    }
}

/** A picture that fills its view and is cropped evenly at the edges, like CSS background-size: cover. */
private class CoverDrawable(private val bitmap: Bitmap, private val underlay: Int) : Drawable() {
    private val paint = Paint(Paint.FILTER_BITMAP_FLAG or Paint.ANTI_ALIAS_FLAG)
    private val matrix = Matrix()

    override fun onBoundsChange(bounds: android.graphics.Rect) {
        val scale = maxOf(bounds.width().toFloat() / bitmap.width, bounds.height().toFloat() / bitmap.height)
        matrix.setScale(scale, scale)
        matrix.postTranslate(bounds.left + (bounds.width() - bitmap.width * scale) / 2f, bounds.top + (bounds.height() - bitmap.height * scale) / 2f)
    }

    override fun draw(canvas: Canvas) {
        canvas.drawColor(underlay)
        canvas.save()
        canvas.clipRect(bounds)
        canvas.drawBitmap(bitmap, matrix, paint)
        canvas.restore()
    }

    override fun setAlpha(alpha: Int) {
        paint.alpha = alpha
    }

    override fun setColorFilter(colorFilter: ColorFilter?) {
        paint.colorFilter = colorFilter
    }

    @Deprecated("Deprecated in Android", ReplaceWith("PixelFormat.OPAQUE"))
    override fun getOpacity(): Int = PixelFormat.OPAQUE
}
