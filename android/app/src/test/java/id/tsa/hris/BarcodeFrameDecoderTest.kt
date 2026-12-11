package id.tsa.hris

import com.google.zxing.BarcodeFormat
import com.google.zxing.MultiFormatWriter
import com.google.zxing.common.BitMatrix
import org.junit.Assert.assertEquals
import org.junit.Test

class BarcodeFrameDecoderTest {

    private fun matrixToPortraitYuv(matrix: BitMatrix, canvasW: Int = 720, canvasH: Int = 960): ByteArray {
        val portrait = ByteArray(canvasW * canvasH) { 0xFF.toByte() }
        val offsetX = (canvasW - matrix.width) / 2
        val offsetY = (canvasH - matrix.height) / 2
        for (y in 0 until matrix.height) {
            for (x in 0 until matrix.width) {
                if (matrix.get(x, y)) {
                    portrait[(offsetY + y) * canvasW + (offsetX + x)] = 0x10.toByte()
                }
            }
        }
        return portrait
    }

    /** Convert desired portrait image (pw x ph) to raw landscape sensor frame (lw=ph, lh=pw) so rotate90CW restores portrait. */
    private fun portraitToLandscapeSensor(portrait: ByteArray, pw: Int, ph: Int): ByteArray {
        val lw = ph
        val lh = pw
        val landscape = ByteArray(lw * lh)
        for (px in 0 until pw) {
            for (py in 0 until ph) {
                val sx = py
                val sy = lh - 1 - px
                landscape[sy * lw + sx] = portrait[py * pw + px]
            }
        }
        return landscape
    }

    @Test
    fun decodesPortraitCode128Code39Ean13AndQrFromLandscapeSensorYuv() {
        val cases = listOf(
            Triple(BarcodeFormat.CODE_128, "ZTEGC98765432", "ZTEGC98765432"),
            Triple(BarcodeFormat.CODE_39, "SN-WHB-001", "SN-WHB-001"),
            Triple(BarcodeFormat.EAN_13, "8991234567891", "8991234567891"),
            Triple(BarcodeFormat.ITF, "123456789012", "123456789012"),
            Triple(BarcodeFormat.CODABAR, "A12345678A", "12345678"),
            Triple(BarcodeFormat.QR_CODE, "ONT-QR-2026-001", "ONT-QR-2026-001"),
        )

        val pw = 720
        val ph = 960
        val lw = ph
        val lh = pw

        for ((format, payload, expected) in cases) {
            val w = if (format == BarcodeFormat.QR_CODE) 320 else 500
            val h = if (format == BarcodeFormat.QR_CODE) 320 else 160
            val matrix = MultiFormatWriter().encode(payload, format, w, h)
            val portrait = matrixToPortraitYuv(matrix, pw, ph)
            val landscape = portraitToLandscapeSensor(portrait, pw, ph)

            // Simulate Qualcomm/MediaTek stride padding (stride = lw + 64) with unpadded last row
            val stride = lw + 64
            val rawWithStride = ByteArray(stride * (lh - 1) + lw) { 0x80.toByte() }
            for (r in 0 until lh) {
                System.arraycopy(landscape, r * lw, rawWithStride, r * stride, lw)
            }

            val packed = BarcodeFrameDecoder.packLuma(rawWithStride, lw, lh, stride)
            val decoded = BarcodeFrameDecoder.decodeYuv(packed, lw, lh, sensorPortraitRotated = true)
            assertEquals("Failed to decode $format ($payload) from portrait-held camera frame", expected, decoded)
        }
    }

    @Test
    fun decodesLandscapeUnrotatedBarcodeToo() {
        val lw = 960
        val lh = 720
        val matrix = MultiFormatWriter().encode("SKU-DIRECT-99", BarcodeFormat.CODE_128, 520, 160)
        val landscape = matrixToPortraitYuv(matrix, lw, lh)

        val decoded = BarcodeFrameDecoder.decodeYuv(landscape, lw, lh, sensorPortraitRotated = true)
        assertEquals("SKU-DIRECT-99", decoded)
    }
}
