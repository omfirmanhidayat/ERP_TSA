package id.tsa.hris

import com.google.zxing.BarcodeFormat
import com.google.zxing.BinaryBitmap
import com.google.zxing.DecodeHintType
import com.google.zxing.MultiFormatReader
import com.google.zxing.PlanarYUVLuminanceSource
import com.google.zxing.common.GlobalHistogramBinarizer
import com.google.zxing.common.HybridBinarizer

/**
 * Pure ZXing YUV luminance frame decoder for 1D/2D warehouse barcodes.
 * Handles Camera2 Y-plane stride packing (including Qualcomm/MediaTek truncated last-row buffers),
 * 90-degree clockwise sensor rotation for portrait-held phones, and multi-pass binarization.
 */
object BarcodeFrameDecoder {
    private val hints: Map<DecodeHintType, Any> = mapOf(
        DecodeHintType.POSSIBLE_FORMATS to listOf(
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
        ),
        DecodeHintType.TRY_HARDER to true,
        DecodeHintType.ALSO_INVERTED to true,
    )

    private val reader = MultiFormatReader().apply { setHints(hints) }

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
     * Decode a barcode/QR payload from packed [width]x[height] luma bytes.
     * Tries center-cropped rotated portrait first (fast & sharpest for 1D SN stickers),
     * then full rotated portrait, then unrotated landscape.
     */
    @Synchronized
    fun decodeYuv(luma: ByteArray, width: Int, height: Int, sensorPortraitRotated: Boolean = true): String? {
        if (width <= 0 || height <= 0 || luma.size < width * height) return null

        if (sensorPortraitRotated) {
            val portrait = rotate90CW(luma, width, height)
            val pw = height
            val ph = width

            // Pass 1: Wide horizontal strip ROI (94% width x 38% height) preserving left/right quiet zones for 1D linear barcodes
            val cropW = (pw * 0.94f).toInt().coerceAtLeast(minOf(pw, 200))
            val cropH = (ph * 0.38f).toInt().coerceAtLeast(minOf(ph, 120))
            val left = ((pw - cropW) / 2).coerceAtLeast(0)
            val top = ((ph - cropH) / 2).coerceAtLeast(0)
            tryDecode(PlanarYUVLuminanceSource(portrait, pw, ph, left, top, cropW, cropH, false))?.let { return it }

            // Pass 2: Full portrait frame
            tryDecode(PlanarYUVLuminanceSource(portrait, pw, ph, 0, 0, pw, ph, false))?.let { return it }
        }

        // Pass 3: Unrotated landscape frame (vertically printed stickers or landscape hold)
        return tryDecode(PlanarYUVLuminanceSource(luma, width, height, 0, 0, width, height, false))
    }

    private fun tryDecode(source: PlanarYUVLuminanceSource): String? {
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
