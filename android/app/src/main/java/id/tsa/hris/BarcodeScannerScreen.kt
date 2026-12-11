package id.tsa.hris

import android.Manifest
import android.annotation.SuppressLint
import android.app.AlertDialog
import android.content.pm.PackageManager
import android.graphics.ImageFormat
import android.graphics.SurfaceTexture
import android.hardware.camera2.CameraCaptureSession
import android.hardware.camera2.CameraCharacteristics
import android.hardware.camera2.CameraDevice
import android.hardware.camera2.CameraManager
import android.hardware.camera2.CaptureRequest
import android.media.AudioManager
import android.media.ImageReader
import android.media.ToneGenerator
import android.os.Handler
import android.os.HandlerThread
import android.text.InputType
import android.util.Size
import android.view.Gravity
import android.view.Surface
import android.view.TextureView
import android.view.View
import android.view.ViewGroup
import android.widget.LinearLayout
import com.google.zxing.BarcodeFormat
import com.google.zxing.BinaryBitmap
import com.google.zxing.DecodeHintType
import com.google.zxing.MultiFormatReader
import com.google.zxing.PlanarYUVLuminanceSource
import com.google.zxing.common.HybridBinarizer
import org.json.JSONArray
import org.json.JSONObject
import java.text.NumberFormat
import java.time.LocalDate
import java.util.Locale
import java.util.concurrent.atomic.AtomicBoolean

private data class ScannedLine(
    val itemId: Int,
    val itemName: String,
    val serialNumber: String,
    val unitValue: Double,
)

private fun scanStatusStyle(status: String?): Pair<String, Int> = when (status) {
    "approved" -> "Disetujui" to R.color.ok
    "rejected" -> "Ditolak" to R.color.danger
    else -> "Menunggu Approval" to R.color.amber_ink
}

private fun formatIdr(value: Double): String {
    val nf = NumberFormat.getNumberInstance(Locale("id", "ID")).apply { maximumFractionDigits = 0 }
    return "Rp ${nf.format(value)}"
}

/**
 * Warehouse remote barcode/serial scanner with live Camera2 + ZXing continuous decoding,
 * server-side unique SN check, scan report submission (e.g. Gudang B -> Gudang A), and approval inbox.
 */
class BarcodeScannerScreen(app: MainActivity) : Screen(app, "Scanner Barcode Gudang") {
    private var tab = if (app.session.profile?.canScanBarcode == true) 0 else 1
    private var refItems: List<JSONObject> = emptyList()
    private var refWarehouses: List<JSONObject> = emptyList()
    private var reportsData: JSONObject? = null

    private var sourceWhField: ChoiceField? = null
    private var targetWhField: ChoiceField? = null
    private var activeItemField: ChoiceField? = null
    private val unitValueField = TextField(app, "unit_value", "Nilai Barang / SN (Rp)", type = InputType.TYPE_CLASS_NUMBER or InputType.TYPE_NUMBER_FLAG_DECIMAL)
    private val manualSnField = TextField(app, "serial_number", "Atau ketik / paste Barcode / SN").apply {
        input.inputType = InputType.TYPE_CLASS_TEXT or InputType.TYPE_TEXT_FLAG_CAP_CHARACTERS
        input.hint = "Misal: ZTEGC1234567"
    }
    private val notesField = TextField(app, "notes", "Catatan Laporan (opsional)", lines = 2)
    private val scanAlert = app.label("", 12.5f, Weight.MEDIUM, R.color.danger).apply { visibility = View.GONE }
    private val scanListBox = app.column()
    private val scanSummaryLabel = app.label("0 / 50 SN · Total Rp 0", 13f, Weight.SEMIBOLD, R.color.fiber_dark)
    private val scannedLines = mutableListOf<ScannedLine>()

    // Live Camera2 state
    private var previewView: TextureView? = null
    private var cameraActive = false
    private var cameraDevice: CameraDevice? = null
    private var captureSession: CameraCaptureSession? = null
    private var imageReader: ImageReader? = null
    private var cameraThread: HandlerThread? = null
    private var cameraHandler: Handler? = null
    private val decoding = AtomicBoolean(false)
    private val checking = AtomicBoolean(false)
    private var lastRejectedCode = ""
    private var lastRejectedAt = 0L

    private val zxingReader = MultiFormatReader().apply {
        setHints(
            mapOf(
                DecodeHintType.POSSIBLE_FORMATS to listOf(
                    BarcodeFormat.CODE_128,
                    BarcodeFormat.CODE_39,
                    BarcodeFormat.EAN_13,
                    BarcodeFormat.EAN_8,
                    BarcodeFormat.UPC_A,
                    BarcodeFormat.QR_CODE,
                    BarcodeFormat.DATA_MATRIX,
                ),
                DecodeHintType.TRY_HARDER to true,
            ),
        )
    }

    override fun onHide() {
        stopCamera()
        super.onHide()
    }

    override fun onPermission() {
        if (cameraActive && app.checkSelfPermission(Manifest.permission.CAMERA) == PackageManager.PERMISSION_GRANTED) {
            previewView?.let { if (it.isAvailable) openCamera(it) }
        }
    }

    override fun load() {
        val canUse = app.session.profile?.canScanBarcode == true
        val canApprove = app.session.profile?.canApproveScan == true

        app.background({
            val refs = if (canUse || canApprove) app.api.get("/inventory/scanner/reference").optJSONObject("data") else null
            val reps = app.api.get("/inventory/scanner/reports").optJSONObject("data")
            refs to reps
        }) { result ->
            result.onSuccess { (refs, reps) ->
                if (refs != null) {
                    refItems = refs.objects("items").filter { it.optBoolean("uses_barcode_scanner", false) }
                    refWarehouses = refs.objects("warehouses")
                    setupReferenceFields()
                }
                reportsData = reps
                render()
            }.onFailure { err ->
                redraw { content.put(empty(err.message ?: "Gagal memuat data scanner gudang.")) }
            }
        }
    }

    private fun setupReferenceFields() {
        if (sourceWhField != null || refWarehouses.isEmpty() || refItems.isEmpty()) return

        val whOptions = refWarehouses.map { it.optInt("id").toString() to "${it.text("code") ?: ""} · ${it.text("name") ?: ""}" }
        sourceWhField = ChoiceField(
            app,
            "warehouse_id",
            "Gudang Lokasi Barang (Scan di sini)",
            whOptions,
            whOptions.lastOrNull()?.first,
        )
        targetWhField = ChoiceField(
            app,
            "target_warehouse_id",
            "Lapor & Minta Approval ke Gudang",
            listOf("" to "— Gudang Pusat / Approver —") + whOptions,
            whOptions.firstOrNull()?.first,
        )
        val itemOptions = refItems.map {
            it.optInt("id").toString() to "${it.text("code") ?: ""} — ${it.text("name") ?: ""}"
        }
        val firstItem = refItems.first()
        activeItemField = ChoiceField(app, "item_id", "Barang yang Discan", itemOptions, firstItem.optInt("id").toString()) { chosenId ->
            val found = refItems.firstOrNull { it.optInt("id").toString() == chosenId }
            val price = found?.optDouble("standard_price", 0.0) ?: 0.0
            unitValueField.input.setText(if (price > 0) price.toLong().toString() else "0")
        }
        val initPrice = firstItem.optDouble("standard_price", 0.0)
        unitValueField.input.setText(if (initPrice > 0) initPrice.toLong().toString() else "0")
    }

    private fun render() {
        val canUse = reportsData?.optBoolean("can_use", app.session.profile?.canScanBarcode == true) == true
        val canApprove = reportsData?.optBoolean("can_approve", app.session.profile?.canApproveScan == true) == true
        val approvals = reportsData?.objects("approvals") ?: emptyList()

        val tabNames = buildList {
            if (canUse) add("Scan & Lapor")
            add("Approval & Riwayat" + if (approvals.isNotEmpty()) " (${approvals.size})" else "")
        }
        tab = tab.coerceIn(0, tabNames.lastIndex)

        redraw {
            if (tabNames.size > 1) {
                content.put(app.panel {
                    put(app.tabs(tabNames, tab) { next ->
                        if (next != tab) {
                            if (canUse && next != 0) stopCamera()
                            tab = next
                            render()
                        }
                    })
                }, bottom = 12)
            }

            if (canUse && tab == 0) {
                drawScanTab()
            } else {
                drawReportsTab(canApprove)
            }
        }
    }

    private fun detach(vararg views: View?) {
        views.forEach { v -> (v?.parent as? ViewGroup)?.removeView(v) }
    }

    private fun drawScanTab() {
        if (refItems.isEmpty()) {
            content.put(empty("Belum ada barang dengan opsi Scanner yang aktif. Aktifkan opsi Scanner di Master Barang / Item."))
            return
        }
        if (refWarehouses.isEmpty()) {
            content.put(empty("Master gudang belum tersedia."))
            return
        }

        detach(sourceWhField, targetWhField, activeItemField, unitValueField, scanAlert, manualSnField, scanSummaryLabel, scanListBox, notesField)

        content.put(app.panel {
            head("Lokasi & Barang Scan", "Scan unik · maks 50 SN")
            pad(12, 10)
            sourceWhField?.let { put(it, bottom = 10) }
            targetWhField?.let { put(it, bottom = 10) }
            activeItemField?.let { put(it, bottom = 10) }
            put(unitValueField, bottom = 6)
        }, bottom = 12)

        content.put(app.panel {
            head("Kamera Barcode / QR Scanner", if (cameraActive) "Aktif" else "Siap")
            pad(12, 10)
            put(app.row {
                fill(app.label("Arahkan kamera ke barcode/SN barang. Kode yang sudah pernah discan otomatis ditolak.", 12f, color = R.color.muted))
                put(app.button(if (cameraActive) "Matikan" else "Mulai Scan", if (cameraActive) ButtonKind.DANGER else ButtonKind.PRIMARY, R.drawable.ic_camera) {
                    if (cameraActive) {
                        stopCamera()
                    } else {
                        cameraActive = true
                    }
                    render()
                }, WRAP, start = 8)
            }, bottom = 10)

            if (cameraActive) {
                val tex = TextureView(app).apply {
                    surfaceTextureListener = object : TextureView.SurfaceTextureListener {
                        override fun onSurfaceTextureAvailable(surface: SurfaceTexture, width: Int, height: Int) {
                            openCameraWithPermission(this@apply)
                        }

                        override fun onSurfaceTextureSizeChanged(surface: SurfaceTexture, width: Int, height: Int) = Unit
                        override fun onSurfaceTextureDestroyed(surface: SurfaceTexture): Boolean {
                            stopCamera()
                            return true
                        }

                        override fun onSurfaceTextureUpdated(surface: SurfaceTexture) = Unit
                    }
                }
                previewView = tex
                put(tex, FULL, height = 220, bottom = 10)
                if (tex.isAvailable) {
                    openCameraWithPermission(tex)
                }
            } else {
                previewView = null
            }

            put(scanAlert, bottom = 8)
            put(app.row {
                gravity = Gravity.BOTTOM
                fill(manualSnField)
                put(app.button("Tambah SN", ButtonKind.PLAIN, R.drawable.ic_plus) {
                    val typed = manualSnField.value ?: ""
                    if (typed.isNotEmpty()) {
                        processScannedSerial(typed, clearManual = true)
                    }
                }, WRAP, start = 8)
            })
        }, bottom = 12)

        refreshScannedListUi()
        content.put(app.panel {
            head("Daftar SN Terbaca", null)
            pad(12, 10)
            put(scanSummaryLabel, bottom = 8)
            put(scanListBox)
        }, bottom = 12)

        content.put(notesField, bottom = 12)
        lateinit var submitBtn: ActionButton
        submitBtn = app.button("Kirim Laporan Scan ke Gudang", ButtonKind.PRIMARY, R.drawable.ic_send) {
            submitScanReport(submitBtn)
        }
        content.put(submitBtn, bottom = 20)
    }

    private fun refreshScannedListUi() {
        val totalVal = scannedLines.sumOf { it.unitValue }
        scanSummaryLabel.text = "${scannedLines.size} / 50 SN · Total ${formatIdr(totalVal)}"
        scanListBox.removeAllViews()

        if (scannedLines.isEmpty()) {
            scanListBox.put(app.label("Belum ada barcode/SN yang terbaca.", 12.5f, color = R.color.muted))
            return
        }

        scannedLines.forEachIndexed { idx, line ->
            if (idx > 0) {
                scanListBox.put(View(app).apply { setBackgroundColor(app.getColor(R.color.line_2)) }, height = 1, top = 6, bottom = 6)
            }
            scanListBox.put(app.row {
                fill(app.column {
                    put(app.label("${idx + 1}. ${line.serialNumber}", 13.5f, Weight.SEMIBOLD))
                    put(app.label("${line.itemName} · ${formatIdr(line.unitValue)}", 12f, color = R.color.muted))
                })
                put(app.button("Hapus", ButtonKind.PLAIN) {
                    scannedLines.removeAt(idx)
                    refreshScannedListUi()
                }, WRAP, start = 8)
            })
        }
    }

    private fun showScanAlert(msg: String?) {
        scanAlert.text = msg ?: ""
        scanAlert.visibility = if (msg.isNullOrBlank()) View.GONE else View.VISIBLE
    }

    private fun processScannedSerial(rawCode: String, clearManual: Boolean = false) {
        val code = rawCode.trim().uppercase(Locale.ROOT)
        if (code.isEmpty()) return

        if (scannedLines.size >= 50) {
            showScanAlert("Maksimal 50 SN per laporan scan sudah tercapai.")
            return
        }
        if (scannedLines.any { it.serialNumber == code }) {
            val now = System.currentTimeMillis()
            if (code != lastRejectedCode || now - lastRejectedAt > 2500L) {
                lastRejectedCode = code
                lastRejectedAt = now
                showScanAlert("SN $code sudah ada dalam daftar scan Anda (harus unik).")
            }
            return
        }
        if (!checking.compareAndSet(false, true)) return

        app.background({
            app.api.get("/inventory/scanner/check?serial=" + java.net.URLEncoder.encode(code, "UTF-8"))
        }) { result ->
            checking.set(false)
            result.onSuccess { res ->
                if (!res.optBoolean("available", false)) {
                    lastRejectedCode = code
                    lastRejectedAt = System.currentTimeMillis()
                    showScanAlert(res.text("message") ?: "Barcode / SN $code sudah pernah discan dan tidak dapat muncul lagi.")
                    return@onSuccess
                }

                // Auto-match SKU barcode if server detected a configured product barcode
                res.optJSONObject("matched_item")?.let { matched ->
                    val matchedId = matched.optInt("id").toString()
                    activeItemField?.let { field ->
                        if (field.value != matchedId) {
                            field.choose(matchedId)
                            val p = matched.optDouble("standard_price", 0.0)
                            if (p > 0) unitValueField.input.setText(p.toLong().toString())
                        }
                    }
                }

                val itemId = activeItemField?.value?.toIntOrNull() ?: refItems.first().optInt("id")
                val itemObj = refItems.firstOrNull { it.optInt("id") == itemId } ?: refItems.first()
                val unitValue = unitValueField.value?.toDoubleOrNull() ?: itemObj.optDouble("standard_price", 0.0)

                if (scannedLines.any { it.serialNumber == code }) return@onSuccess
                scannedLines.add(
                    ScannedLine(
                        itemId = itemObj.optInt("id"),
                        itemName = itemObj.text("name") ?: itemObj.text("code") ?: "Barang",
                        serialNumber = code,
                        unitValue = unitValue,
                    ),
                )
                if (clearManual) manualSnField.input.setText("")
                showScanAlert(null)
                runCatching { ToneGenerator(AudioManager.STREAM_NOTIFICATION, 75).startTone(ToneGenerator.TONE_PROP_BEEP, 120) }
                refreshScannedListUi()
            }.onFailure { err ->
                showScanAlert(err.message ?: "Gagal memeriksa keunikan SN ke server.")
            }
        }
    }

    private fun submitScanReport(btn: ActionButton) {
        if (scannedLines.isEmpty()) {
            showScanAlert("Scan atau tambahkan minimal 1 Serial Number terlebih dahulu.")
            return
        }
        val whId = sourceWhField?.value?.toIntOrNull() ?: return
        val targetId = targetWhField?.value?.toIntOrNull()
        val body = buildMap<String, Any?> {
            put("warehouse_id", whId)
            targetId?.let { put("target_warehouse_id", it) }
            put("scan_date", LocalDate.now().toString())
            notesField.value?.let { put("notes", it) }
            put("lines", JSONArray().apply {
                scannedLines.forEach { line ->
                    put(JSONObject().apply {
                        put("item_id", line.itemId)
                        put("serial_number", line.serialNumber)
                        put("unit_value", line.unitValue)
                    })
                }
            })
        }

        btn.busy("Mengirim…")
        app.background({ app.api.post("/inventory/scanner/reports", body) }) { result ->
            btn.busy(null)
            result.onSuccess { res ->
                app.toast(res.text("message") ?: "Laporan scan terkirim ke gudang.")
                scannedLines.clear()
                notesField.input.setText("")
                stopCamera()
                load()
            }.onFailure { err ->
                showScanAlert(err.message ?: "Gagal mengirim laporan scan.")
            }
        }
    }

    private fun drawReportsTab(canApprove: Boolean) {
        val approvals = reportsData?.objects("approvals") ?: emptyList()
        val mine = reportsData?.objects("mine") ?: emptyList()

        if (canApprove) {
            content.put(app.panel {
                head("Menunggu Approval Gudang", "${approvals.size} laporan")
                if (approvals.isEmpty()) {
                    put(empty("Tidak ada laporan scan yang menunggu persetujuan."))
                }
                approvals.forEachIndexed { idx, row ->
                    if (idx > 0) line()
                    put(renderReportCard(row, showActions = true))
                }
            }, bottom = 12)
        }

        content.put(app.panel {
            head("Laporan Scan Saya", "${mine.size} laporan")
            if (mine.isEmpty()) {
                put(empty("Belum ada laporan hasil scan yang dikirim."))
            }
            mine.forEachIndexed { idx, row ->
                if (idx > 0) line()
                put(renderReportCard(row, showActions = false))
            }
        }, bottom = 20)
    }

    private fun renderReportCard(row: JSONObject, showActions: Boolean): LinearLayout = app.column {
        pad(14, 12)
        val (statusText, statusColor) = scanStatusStyle(row.text("status"))
        val totalQty = row.optInt("total_quantity")
        val totalVal = formatIdr(row.optDouble("total_value"))
        val whName = row.text("warehouse") ?: "Gudang"
        val targetWh = row.text("target_warehouse")?.let { " → $it" } ?: ""
        val snPreview = row.objects("items").take(5).joinToString(", ") { "${it.text("name") ?: ""}: ${it.text("serial_number") ?: ""}" }

        put(app.row {
            fill(app.label(row.text("document_number") ?: "SCN", 14.5f, Weight.SEMIBOLD))
            put(app.label(statusText, 12f, Weight.SEMIBOLD, statusColor), WRAP)
        }, bottom = 4)
        put(app.label("$whName$targetWh · ${row.text("scanner") ?: ""} · ${row.text("scan_date_label") ?: ""}", 12.5f, color = R.color.muted), bottom = 4)
        put(app.label("$totalQty SN · Nilai $totalVal", 13.5f, Weight.MEDIUM), bottom = 4)
        if (snPreview.isNotBlank()) {
            put(app.label(snPreview, 12f, color = R.color.muted), bottom = 6)
        }
        row.text("rejection_reason")?.takeIf { it.isNotBlank() }?.let { reason ->
            put(app.label("Alasan tolak: $reason", 12f, color = R.color.danger), bottom = 6)
        }

        if (showActions && row.text("status") == "pending") {
            val reportId = row.optInt("id")
            put(app.row {
                fill(app.button("Setujui & Posting", ButtonKind.PRIMARY, R.drawable.ic_check) {
                    decideReport(reportId, "approve", null)
                })
                put(app.button("Tolak", ButtonKind.DANGER, R.drawable.ic_x) {
                    promptReject(reportId)
                }, WRAP, start = 8)
            }, top = 4)
        }
    }

    private fun promptReject(reportId: Int) {
        val reasonInput = android.widget.EditText(app).apply {
            hint = "Alasan penolakan (wajib diisi)"
            pad(12, 10)
        }
        AlertDialog.Builder(app)
            .setTitle("Tolak Laporan Scan")
            .setView(reasonInput)
            .setPositiveButton("Tolak") { _, _ ->
                val reason = reasonInput.text.toString().trim()
                if (reason.isEmpty()) {
                    app.toast("Alasan penolakan wajib diisi.")
                } else {
                    decideReport(reportId, "reject", reason)
                }
            }
            .setNegativeButton("Batal", null)
            .show()
    }

    private fun decideReport(reportId: Int, decision: String, reason: String?) {
        val body = buildMap<String, Any?> {
            put("decision", decision)
            reason?.let { put("rejection_reason", it) }
        }
        app.background({ app.api.post("/inventory/scanner/reports/$reportId/decide", body) }) { result ->
            result.onSuccess { res ->
                app.toast(res.text("message") ?: "Keputusan disimpan.")
                app.refreshProfile()
                load()
            }.onFailure { err ->
                app.toast(err.message ?: "Gagal memproses keputusan.")
            }
        }
    }

    private fun openCameraWithPermission(tex: TextureView) {
        if (app.checkSelfPermission(Manifest.permission.CAMERA) != PackageManager.PERMISSION_GRANTED) {
            app.requestPermissions(arrayOf(Manifest.permission.CAMERA), 21)
            return
        }
        openCamera(tex)
    }

    @SuppressLint("MissingPermission")
    private fun openCamera(tex: TextureView) {
        if (cameraDevice != null) return
        val thread = HandlerThread("TrivoBarcodeScanner").apply { start() }
        val handler = Handler(thread.looper)
        cameraThread = thread
        cameraHandler = handler

        val manager = app.getSystemService(CameraManager::class.java)
        val cameraId = manager.cameraIdList.firstOrNull { id ->
            manager.getCameraCharacteristics(id).get(CameraCharacteristics.LENS_FACING) == CameraCharacteristics.LENS_FACING_BACK
        } ?: manager.cameraIdList.firstOrNull() ?: return

        val streamMap = manager.getCameraCharacteristics(cameraId).get(CameraCharacteristics.SCALER_STREAM_CONFIGURATION_MAP)
        val previewSize = chooseSize(streamMap?.getOutputSizes(SurfaceTexture::class.java), 1280, 720)
        val analyzeSize = chooseSize(streamMap?.getOutputSizes(ImageFormat.YUV_420_888), 640, 480)
        tex.surfaceTexture?.setDefaultBufferSize(previewSize.width, previewSize.height)

        val reader = ImageReader.newInstance(analyzeSize.width, analyzeSize.height, ImageFormat.YUV_420_888, 2).apply {
            setOnImageAvailableListener({ imgReader ->
                val image = imgReader.acquireLatestImage() ?: return@setOnImageAvailableListener
                try {
                    if (!cameraActive || !decoding.compareAndSet(false, true)) return@setOnImageAvailableListener
                    val plane = image.planes[0]
                    val width = image.width
                    val height = image.height
                    val rowStride = plane.rowStride
                    val buf = plane.buffer
                    val raw = ByteArray(buf.remaining())
                    buf.get(raw)
                    val packed = if (rowStride == width) {
                        raw
                    } else {
                        ByteArray(width * height).also { dst ->
                            for (r in 0 until height) {
                                System.arraycopy(raw, r * rowStride, dst, r * width, width)
                            }
                        }
                    }
                    val source = PlanarYUVLuminanceSource(packed, width, height, 0, 0, width, height, false)
                    val result = runCatching { zxingReader.decodeWithState(BinaryBitmap(HybridBinarizer(source))) }.getOrNull()
                    if (result != null && result.text.isNotBlank()) {
                        val decoded = result.text
                        app.runOnUiThread {
                            if (cameraActive) processScannedSerial(decoded)
                        }
                    }
                } finally {
                    zxingReader.reset()
                    decoding.set(false)
                    image.close()
                }
            }, handler)
        }
        imageReader = reader

        runCatching {
            manager.openCamera(cameraId, object : CameraDevice.StateCallback() {
                override fun onOpened(device: CameraDevice) {
                    cameraDevice = device
                    val surface = Surface(tex.surfaceTexture ?: return)
                    val targets = listOf(surface, reader.surface)
                    @Suppress("DEPRECATION")
                    device.createCaptureSession(targets, object : CameraCaptureSession.StateCallback() {
                        override fun onConfigured(session: CameraCaptureSession) {
                            captureSession = session
                            val req = device.createCaptureRequest(CameraDevice.TEMPLATE_PREVIEW).apply {
                                addTarget(surface)
                                addTarget(reader.surface)
                                set(CaptureRequest.CONTROL_AF_MODE, CaptureRequest.CONTROL_AF_MODE_CONTINUOUS_PICTURE)
                            }
                            runCatching { session.setRepeatingRequest(req.build(), null, handler) }
                        }

                        override fun onConfigureFailed(session: CameraCaptureSession) = Unit
                    }, handler)
                }

                override fun onDisconnected(device: CameraDevice) = stopCamera()
                override fun onError(device: CameraDevice, error: Int) = stopCamera()
            }, handler)
        }
    }

    private fun chooseSize(choices: Array<Size>?, targetW: Int, targetH: Int): Size {
        val list = choices?.toList().orEmpty()
        return list.filter { it.width <= targetW && it.height <= targetH }.maxByOrNull { it.width * it.height }
            ?: list.minByOrNull { it.width * it.height }
            ?: Size(targetW, targetH)
    }

    private fun stopCamera() {
        cameraActive = false
        runCatching { captureSession?.close() }
        captureSession = null
        runCatching { cameraDevice?.close() }
        cameraDevice = null
        runCatching { imageReader?.close() }
        imageReader = null
        runCatching { cameraThread?.quitSafely() }
        cameraThread = null
        cameraHandler = null
        decoding.set(false)
    }
}
