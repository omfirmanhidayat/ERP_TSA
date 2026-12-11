package id.tsa.hris

import com.google.zxing.BarcodeFormat
import com.google.zxing.BinaryBitmap
import com.google.zxing.DecodeHintType
import com.google.zxing.MultiFormatReader
import com.google.zxing.PlanarYUVLuminanceSource
import com.google.zxing.common.GlobalHistogramBinarizer
import com.google.zxing.common.HybridBinarizer

/**
 * High-speed ZXing YUV luminance decoder for 1D linear barcodes and 2D QR codes.
 * Designed to avoid stalling the Camera2 callback thread by extracting only the
 * center targeting strip first with a fast non-inverted pass, falling back to full
 * deep-harder passes only when needed.
 */
object BarcodeFrameDecoder {
    private val formats = listOf(
        BarcodeFormat.CODE_128,
        BarcodeFormat.CODE_39,
        BarcodeFormat.CODE_93,
        BarcodeFormat.EAN_13,
        BarcodeFormat.EAN_8,
        BarcodeFormat.UPC_A,
        BarcodeFormat.UPC_E,
        BarcodeFormat.ITF,
        BarcodeFormat.CODABAR,
        BarcodeFormat.RSS_14,
        BarcodeFormat.RSS_EXPANDED,
        BarcodeFormat.QR_CODE,
        BarcodeFormat.DATA_MATRIX,
        BarcodeFormat.PDF_417,
        BarcodeFormat.AZTEC,
    )

    private val fastHints: Map<DecodeHintType, Any> = mapOf(
        DecodeHintType.POSSIBLE_FORMATS to formats,
    )

    private val deepHints: Map<DecodeHintType, Any> = mapOf(
        DecodeHintType.POSSIBLE_FORMATS to formats,
        DecodeHintType.TRY_HARDER to true,
        DecodeHintType.ALSO_INVERTED to true,
    )

    private val fastReader = MultiFormatReader().apply { setHints(fastHints) }
    private val deepReader = MultiFormatReader().apply { setHints(deepHints) }

    /**
     * Extract tightly packed width*height luma bytes from a Y-plane ByteArray with arbitrary [rowStride].
     * Guards the last row in case hardware omits trailing padding bytes.
     */
    fun packLuma(raw: ByteArray, width: Int, height: Int, rowStride: Int): ByteArray {
        val total = width * height
        if (rowStride <= width && raw.size >= total) {
            return if (raw.size == total) raw else raw.copyOf(total)
        }
        val packed = ByteArray(total)
        for (row in 0 until height) {
            val srcOffset = row * rowStride
            if (srcOffset >= raw.size) break
            val copyLen = minOf(width, raw.size - srcOffset)
            System.arraycopy(raw, srcOffset, packed, row * width, copyLen)
        }
        return packed
    }

    /** Rotate packed [width]x[height] luma 90 degrees clockwise -> [height]x[width]. */
    fun rotate90CW(luma: ByteArray, width: Int, height: Int): ByteArray {
        val rotated = ByteArray(width * height)
        var dstIdx = 0
        for (x in 0 until width) {
            for (y in height - 1 downTo 0) {
                rotated[dstIdx++] = luma[y * width + x]
            }
        }
        return rotated
    }

    /**
     * Rotate only the center strip region matching portrait [left..left+cropW) x [top..top+cropH)
     * directly from landscape [width]x[height] luma, cutting CPU work by ~65% for fast 1D scanning.
     */
    private fun extractRotatedCenterStrip(
        luma: ByteArray,
        width: Int,
        height: Int,
        left: Int,
        top: Int,
        cropW: Int,
        cropH: Int,
    ): ByteArray {
        val strip = ByteArray(cropW * cropH)
        var dstIdx = 0
        for (x in top until (top + cropH)) {
            val colEnd = left + cropW
            for (px in left until colEnd) {
                val srcY = height - 1 - px
                strip[dstIdx++] = luma[srcY * width + x]
            }
        }
        return strip
    }

    /** Pack Y-plane raw buffer and decode in a single background-executor call. */
    fun decodeFast(raw: ByteArray, width: Int, height: Int, rowStride: Int): String? =
        decodeYuv(packLuma(raw, width, height, rowStride), width, height, sensorPortraitRotated = true)

    /**
     * Decode a barcode/QR payload from packed [width]x[height] luma bytes.
     * Pass 1: fast decode of rotated center strip (92% width x 42% height) -> ultra low latency.
     * Pass 2: deep decode of full rotated portrait frame.
     * Pass 3: deep decode of unrotated landscape frame (vertically oriented stickers).
     */
    @Synchronized
    fun decodeYuv(luma: ByteArray, width: Int, height: Int, sensorPortraitRotated: Boolean = true): String? {
        if (width <= 0 || height <= 0 || luma.size < width * height) return null

        if (sensorPortraitRotated) {
            val pw = height
            val ph = width
            val cropW = (pw * 0.92f).toInt().coerceAtLeast(minOf(pw, 200))
            val cropH = (ph * 0.42f).toInt().coerceAtLeast(minOf(ph, 140))
            val left = ((pw - cropW) / 2).coerceAtLeast(0)
            val top = ((ph - cropH) / 2).coerceAtLeast(0)

            val strip = extractRotatedCenterStrip(luma, width, height, left, top, cropW, cropH)
            val stripSource = PlanarYUVLuminanceSource(strip, cropW, cropH, 0, 0, cropW, cropH, false)
            tryDecode(stripSource, fastReader)?.let { return it }
            tryDecode(stripSource, deepReader)?.let { return it }

            val portrait = rotate90CW(luma, width, height)
            tryDecode(PlanarYUVLuminanceSource(portrait, pw, ph, 0, 0, pw, ph, false), deepReader)?.let { return it }
        }

        return tryDecode(PlanarYUVLuminanceSource(luma, width, height, 0, 0, width, height, false), deepReader)
    }

    private fun tryDecode(source: PlanarYUVLuminanceSource, reader: MultiFormatReader): String? {
        runCatching {
            val res = reader.decodeWithState(BinaryBitmap(GlobalHistogramBinarizer(source)))
            if (res.text.isNotBlank()) return res.text.trim()
        }
        reader.reset()

        runCatching {
            val res = reader.decodeWithState(BinaryBitmap(HybridBinarizer(source)))
            if (res.text.isNotBlank()) return res.text.trim()
        }
        reader.reset()
        return null
    }
}
