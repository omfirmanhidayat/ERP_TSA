package id.tsa.hris

import android.Manifest
import android.annotation.SuppressLint
import android.app.AlertDialog
import android.content.pm.PackageManager
import android.graphics.ImageFormat
import android.graphics.Matrix
import android.graphics.Outline
import android.graphics.SurfaceTexture
import android.graphics.drawable.GradientDrawable
import android.hardware.camera2.CameraCaptureSession
import android.hardware.camera2.CameraCharacteristics
import android.hardware.camera2.CameraDevice
import android.hardware.camera2.CameraManager
import android.hardware.camera2.CameraMetadata
import android.hardware.camera2.CaptureRequest
import android.media.AudioAttributes
import android.media.AudioFormat
import android.media.AudioTrack
import android.media.ImageReader
import android.os.Handler
import android.os.HandlerThread
import android.os.Looper
import android.text.InputType
import android.util.Range
import android.util.Size
import android.view.Gravity
import android.view.Surface
import android.view.TextureView
import android.view.View
import android.view.ViewGroup
import android.view.ViewOutlineProvider
import android.widget.FrameLayout
import android.widget.LinearLayout
import org.json.JSONArray
import org.json.JSONObject
import java.text.NumberFormat
import java.time.LocalDate
import java.util.Locale
import java.util.concurrent.Executors
import java.util.concurrent.atomic.AtomicBoolean
import kotlin.math.PI
import kotlin.math.sin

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

    // Live Camera2, trigger-mode, & audio feedback state
    private var previewView: TextureView? = null
    private var cameraActive = false
    private var torchEnabled = false
    private var hasFlash = false
    private var flashBtn: ActionButton? = null
    private var showManualInput = false
    private val scanArmed = AtomicBoolean(false)
    private var cameraDevice: CameraDevice? = null
    private var captureSession: CameraCaptureSession? = null
    private var previewRequestBuilder: CaptureRequest.Builder? = null
    private var activePreviewSize: Size = Size(1280, 720)
    private var imageReader: ImageReader? = null
    private var cameraThread: HandlerThread? = null
    private var cameraHandler: Handler? = null
    private val decoding = AtomicBoolean(false)
    private val checking = AtomicBoolean(false)
    private var lastRejectedCode = ""
    private var lastRejectedAt = 0L
    private val decodeExecutor = Executors.newSingleThreadExecutor()
    private val audioExecutor = Executors.newSingleThreadExecutor()
    private val uiHandler = Handler(Looper.getMainLooper())
    private var triggerBtn: ActionButton? = null
    private var laserView: View? = null
    private val reticleStroke = GradientDrawable().apply {
        setColor(0x00000000)
        setStroke(app.dp(2), 0xAAFFFFFF.toInt())
        cornerRadius = app.dp(14).toFloat()
    }
    private val scanHintBadge = app.label("Siap — arahkan barcode lalu tekan tombol SCAN", 11.5f, Weight.SEMIBOLD, R.color.white).apply {
        background = GradientDrawable().apply {
            setColor(0xB30F172A.toInt())
            cornerRadius = app.dp(999).toFloat()
        }
        pad(12, 5)
    }
    private val scanTimeoutRunnable = Runnable {
        if (scanArmed.compareAndSet(true, false)) {
            updateScanVisualState("Tidak ada barcode terbaca — dekatkan & tekan SCAN lagi")
            playScanBeep(success = false)
        }
    }
    private val resetReticleRunnable = Runnable {
        if (!scanArmed.get()) {
            updateScanVisualState()
        }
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
            head("1. Pilih Gudang & Barang", "Maks 50 SN unik")
            pad(12, 10)
            sourceWhField?.let { put(it, bottom = 10) }
            targetWhField?.let { put(it, bottom = 10) }
            activeItemField?.let { put(it, bottom = 10) }
            put(unitValueField, bottom = 6)
        }, bottom = 12)

        content.put(app.panel {
            head("2. Scan QR & Barcode Batang", if (!cameraActive) "Kamera Siap" else if (scanArmed.get()) "Memindai…" else "Siap Scan")
            pad(12, 10)
            put(app.row {
                fill(app.label(
                    if (cameraActive) "Arahkan barcode ke kotak lalu tekan tombol SCAN di bawah." else "Tekan tombol SCAN di bawah untuk membuka kamera.",
                    12.5f,
                    color = R.color.muted,
                ))
                if (cameraActive) {
                    val fBtn = app.button(if (torchEnabled) "Flash On" else "Flash", ButtonKind.PLAIN, R.drawable.ic_sun) {
                        toggleTorch()
                    }
                    flashBtn = fBtn
                    put(fBtn, WRAP, start = 6)
                    put(app.button("Tutup", ButtonKind.PLAIN, R.drawable.ic_x) {
                        stopCamera()
                        render()
                    }, WRAP, start = 6)
                } else {
                    flashBtn = null
                }
            }, bottom = 10)

            if (cameraActive) {
                detach(scanHintBadge)
                val tex = TextureView(app).apply {
                    surfaceTextureListener = object : TextureView.SurfaceTextureListener {
                        override fun onSurfaceTextureAvailable(surface: SurfaceTexture, width: Int, height: Int) {
                            configurePreviewTransform(this@apply, width, height)
                            openCameraWithPermission(this@apply)
                        }

                        override fun onSurfaceTextureSizeChanged(surface: SurfaceTexture, width: Int, height: Int) {
                            configurePreviewTransform(this@apply, width, height)
                        }

                        override fun onSurfaceTextureDestroyed(surface: SurfaceTexture): Boolean {
                            stopCamera()
                            return true
                        }

                        override fun onSurfaceTextureUpdated(surface: SurfaceTexture) = Unit
                    }
                    setOnClickListener {
                        triggerAutoFocus()
                        scanHintBadge.text = "Memfokuskan kamera…"
                    }
                }
                previewView = tex

                val reticle = View(app).apply { background = reticleStroke }
                val laser = View(app).apply {
                    setBackgroundColor(0xFFEF4444.toInt())
                    visibility = if (scanArmed.get()) View.VISIBLE else View.INVISIBLE
                }
                laserView = laser

                val previewBox = FrameLayout(app).apply {
                    setBackgroundColor(0xFF0F172A.toInt())
                    clipToOutline = true
                    outlineProvider = object : ViewOutlineProvider() {
                        override fun getOutline(view: View, outline: Outline) {
                            outline.setRoundRect(0, 0, view.width, view.height, app.dp(14).toFloat())
                        }
                    }
                    addView(tex, FrameLayout.LayoutParams(FULL, FULL))
                    addView(reticle, FrameLayout.LayoutParams(app.dp(280), app.dp(118), Gravity.CENTER))
                    addView(laser, FrameLayout.LayoutParams(app.dp(256), app.dp(2), Gravity.CENTER))
                    addView(scanHintBadge, FrameLayout.LayoutParams(WRAP, WRAP, Gravity.BOTTOM or Gravity.CENTER_HORIZONTAL).apply {
                        bottomMargin = app.dp(10)
                    })
                }
                put(previewBox, FULL, height = 270, bottom = 10)
                if (tex.isAvailable) {
                    configurePreviewTransform(tex, tex.width, tex.height)
                    openCameraWithPermission(tex)
                }
            } else {
                previewView = null
                laserView = null
            }

            // Primary handheld-style trigger button: scans ONLY when operator presses it
            val btn = app.button(
                when {
                    !cameraActive -> "Buka Kamera & Scan"
                    scanArmed.get() -> "Batalkan Scan"
                    scannedLines.isNotEmpty() -> "TEKAN UNTUK SCAN BERIKUTNYA"
                    else -> "TEKAN UNTUK SCAN"
                },
                if (scanArmed.get()) ButtonKind.DANGER else ButtonKind.PRIMARY,
                if (scanArmed.get()) R.drawable.ic_x else R.drawable.ic_camera,
            ) {
                if (!cameraActive) {
                    cameraActive = true
                    armScan()
                    render()
                } else if (scanArmed.get()) {
                    disarmScan("Scan dibatalkan — tekan tombol SCAN saat siap")
                } else {
                    armScan()
                }
            }
            triggerBtn = btn
            put(btn, FULL, bottom = 8)
            updateScanVisualState()

            put(scanAlert, bottom = 6)

            put(app.button(if (showManualInput) "Sembunyikan Input Manual" else "Atau Input SN Manual", ButtonKind.PLAIN, R.drawable.ic_edit) {
                showManualInput = !showManualInput
                render()
            }, WRAP, bottom = if (showManualInput) 8 else 0)

            if (showManualInput) {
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
            }
        }, bottom = 12)

        refreshScannedListUi()
        content.put(app.panel {
            head("3. Daftar SN Terscan", null)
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

    private fun armScan() {
        uiHandler.removeCallbacks(scanTimeoutRunnable)
        uiHandler.removeCallbacks(resetReticleRunnable)
        showScanAlert(null)
        scanArmed.set(true)
        updateScanVisualState("Memindai… arahkan garis merah ke barcode")
        uiHandler.postDelayed(scanTimeoutRunnable, 5_000L)
    }

    private fun disarmScan(statusMessage: String? = null) {
        uiHandler.removeCallbacks(scanTimeoutRunnable)
        scanArmed.set(false)
        updateScanVisualState(statusMessage)
    }

    private fun flashReticle(colorHex: Int, message: String) {
        uiHandler.removeCallbacks(resetReticleRunnable)
        reticleStroke.setStroke(app.dp(3), colorHex)
        laserView?.visibility = View.INVISIBLE
        scanHintBadge.text = message
        triggerBtn?.rename(
            if (scannedLines.isNotEmpty()) "TEKAN UNTUK SCAN BERIKUTNYA" else "TEKAN UNTUK SCAN",
            R.drawable.ic_camera,
        )
        uiHandler.postDelayed(resetReticleRunnable, 1_400L)
    }

    private fun updateScanVisualState(customHint: String? = null) {
        val armed = scanArmed.get()
        reticleStroke.setStroke(app.dp(if (armed) 3 else 2), if (armed) 0xFF38BDF8.toInt() else 0xAAFFFFFF.toInt())
        laserView?.visibility = if (armed) View.VISIBLE else View.INVISIBLE
        scanHintBadge.text = customHint ?: if (armed) {
            "Memindai… arahkan garis merah ke barcode"
        } else {
            "Siap — arahkan barcode lalu tekan tombol SCAN"
        }
        if (cameraActive) {
            triggerBtn?.rename(
                when {
                    armed -> "Batalkan Scan"
                    scannedLines.isNotEmpty() -> "TEKAN UNTUK SCAN BERIKUTNYA"
                    else -> "TEKAN UNTUK SCAN"
                },
                if (armed) R.drawable.ic_x else R.drawable.ic_camera,
            )
        }
    }

    private fun processScannedSerial(rawCode: String, clearManual: Boolean = false) {
        val code = rawCode.trim().uppercase(Locale.ROOT)
        if (code.isEmpty()) return
        disarmScan()

        if (scannedLines.size >= 50) {
            showScanAlert("Maksimal 50 SN per laporan scan sudah tercapai.")
            flashReticle(0xFFEF4444.toInt(), "Maksimal 50 SN tercapai")
            playScanBeep(success = false)
            return
        }
        if (scannedLines.any { it.serialNumber == code }) {
            val now = System.currentTimeMillis()
            if (code != lastRejectedCode || now - lastRejectedAt > 2500L) {
                lastRejectedCode = code
                lastRejectedAt = now
                showScanAlert("SN $code sudah ada dalam daftar scan Anda (harus unik).")
                flashReticle(0xFFEF4444.toInt(), "Duplikat: $code")
                playScanBeep(success = false)
            }
            return
        }
        if (!checking.compareAndSet(false, true)) return
        scanHintBadge.text = "Memeriksa $code…"

        app.background({
            app.api.get("/inventory/scanner/check?serial=" + java.net.URLEncoder.encode(code, "UTF-8"))
        }) { result ->
            checking.set(false)
            result.onSuccess { res ->
                if (!res.optBoolean("available", false)) {
                    lastRejectedCode = code
                    lastRejectedAt = System.currentTimeMillis()
                    showScanAlert(res.text("message") ?: "Barcode / SN $code sudah pernah discan dan tidak dapat muncul lagi.")
                    flashReticle(0xFFEF4444.toInt(), "Ditolak: SN sudah terdaftar")
                    playScanBeep(success = false)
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
                flashReticle(0xFF22C55E.toInt(), "Berhasil terscan: $code (${scannedLines.size}/50)")
                playScanBeep(success = true)
                refreshScannedListUi()
            }.onFailure { err ->
                flashReticle(0xFFEF4444.toInt(), "Gagal verifikasi SN")
                showScanAlert(err.message ?: "Gagal memeriksa keunikan SN ke server.")
                playScanBeep(success = false)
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

        val chars = manager.getCameraCharacteristics(cameraId)
        hasFlash = chars.get(CameraCharacteristics.FLASH_INFO_AVAILABLE) == true
        val streamMap = chars.get(CameraCharacteristics.SCALER_STREAM_CONFIGURATION_MAP)
        val previewSize = chooseSize(streamMap?.getOutputSizes(SurfaceTexture::class.java), 1280, 720)
        val analyzeSize = chooseScanSize(streamMap?.getOutputSizes(ImageFormat.YUV_420_888))
        activePreviewSize = previewSize
        tex.surfaceTexture?.setDefaultBufferSize(previewSize.width, previewSize.height)
        if (tex.width > 0 && tex.height > 0) {
            app.runOnUiThread { configurePreviewTransform(tex, tex.width, tex.height) }
        }

        val afModes = chars.get(CameraCharacteristics.CONTROL_AF_AVAILABLE_MODES)?.toSet() ?: emptySet()
        val chosenAf = when {
            CaptureRequest.CONTROL_AF_MODE_CONTINUOUS_PICTURE in afModes -> CaptureRequest.CONTROL_AF_MODE_CONTINUOUS_PICTURE
            CaptureRequest.CONTROL_AF_MODE_CONTINUOUS_VIDEO in afModes -> CaptureRequest.CONTROL_AF_MODE_CONTINUOUS_VIDEO
            CaptureRequest.CONTROL_AF_MODE_AUTO in afModes -> CaptureRequest.CONTROL_AF_MODE_AUTO
            else -> null
        }

        val fpsRange = chooseFpsRange(chars.get(CameraCharacteristics.CONTROL_AE_AVAILABLE_TARGET_FPS_RANGES))

        val reader = ImageReader.newInstance(analyzeSize.width, analyzeSize.height, ImageFormat.YUV_420_888, 3).apply {
            setOnImageAvailableListener({ imgReader ->
                val image = imgReader.acquireLatestImage() ?: return@setOnImageAvailableListener
                // Fast drop when not armed or already decoding — keeps preview at full 30-60 FPS!
                if (!cameraActive || !scanArmed.get() || checking.get() || !decoding.compareAndSet(false, true)) {
                    image.close()
                    return@setOnImageAvailableListener
                }
                val raw: ByteArray
                val width: Int
                val height: Int
                val rowStride: Int
                try {
                    val plane = image.planes[0]
                    width = image.width
                    height = image.height
                    rowStride = plane.rowStride
                    val buf = plane.buffer
                    raw = ByteArray(buf.remaining())
                    buf.get(raw)
                } finally {
                    // Close Image BEFORE decoding so Camera2 HAL buffers are never stalled!
                    image.close()
                }
                decodeExecutor.execute {
                    try {
                        if (!cameraActive || !scanArmed.get()) return@execute
                        val decoded = BarcodeFrameDecoder.decodeFast(raw, width, height, rowStride)
                        if (!decoded.isNullOrBlank() && scanArmed.compareAndSet(true, false)) {
                            app.runOnUiThread {
                                if (cameraActive) processScannedSerial(decoded)
                            }
                        }
                    } finally {
                        decoding.set(false)
                    }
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
                            val builder = device.createCaptureRequest(CameraDevice.TEMPLATE_PREVIEW).apply {
                                addTarget(surface)
                                addTarget(reader.surface)
                                set(CaptureRequest.CONTROL_AE_MODE, CaptureRequest.CONTROL_AE_MODE_ON)
                                fpsRange?.let { set(CaptureRequest.CONTROL_AE_TARGET_FPS_RANGE, it) }
                                chosenAf?.let { set(CaptureRequest.CONTROL_AF_MODE, it) }
                                set(
                                    CaptureRequest.FLASH_MODE,
                                    if (torchEnabled) CaptureRequest.FLASH_MODE_TORCH else CaptureRequest.FLASH_MODE_OFF,
                                )
                            }
                            previewRequestBuilder = builder
                            runCatching { session.setRepeatingRequest(builder.build(), null, handler) }
                        }

                        override fun onConfigureFailed(session: CameraCaptureSession) = Unit
                    }, handler)
                }

                override fun onDisconnected(device: CameraDevice) = stopCamera()
                override fun onError(device: CameraDevice, error: Int) = stopCamera()
            }, handler)
        }
    }

    private fun chooseFpsRange(ranges: Array<Range<Int>>?): Range<Int>? {
        val list = ranges?.toList().orEmpty()
        if (list.isEmpty()) return null
        return list.filter { it.upper == 30 }.maxByOrNull { it.lower }
            ?: list.filter { it.upper in 24..30 }.maxByOrNull { it.upper * 100 + it.lower }
            ?: list.maxByOrNull { it.upper }
    }

    private fun configurePreviewTransform(tex: TextureView, viewW: Int, viewH: Int) {
        if (viewW <= 0 || viewH <= 0) return
        // Rear sensor buffers are landscape; in portrait view their displayed dimensions swap
        val bufW = activePreviewSize.height.toFloat()
        val bufH = activePreviewSize.width.toFloat()
        val scaleX = viewW / bufW
        val scaleY = viewH / bufH
        val scale = maxOf(scaleX, scaleY)
        val matrix = Matrix().apply {
            setScale(scale / scaleX, scale / scaleY, viewW / 2f, viewH / 2f)
        }
        tex.setTransform(matrix)
    }

    private fun toggleTorch() {
        if (!hasFlash) {
            app.toast("Perangkat ini tidak memiliki lampu flash.")
            return
        }
        val session = captureSession
        val builder = previewRequestBuilder
        val handler = cameraHandler
        if (session == null || builder == null || handler == null) {
            app.toast("Kamera masih dibuka, tunggu sebentar…")
            return
        }
        torchEnabled = !torchEnabled
        builder.set(CaptureRequest.CONTROL_AE_MODE, CaptureRequest.CONTROL_AE_MODE_ON)
        builder.set(
            CaptureRequest.FLASH_MODE,
            if (torchEnabled) CaptureRequest.FLASH_MODE_TORCH else CaptureRequest.FLASH_MODE_OFF,
        )
        runCatching { session.setRepeatingRequest(builder.build(), null, handler) }
        flashBtn?.rename(if (torchEnabled) "Flash On" else "Flash", R.drawable.ic_sun)
    }

    private fun triggerAutoFocus() {
        val session = captureSession ?: return
        val builder = previewRequestBuilder ?: return
        val handler = cameraHandler ?: return
        runCatching {
            builder.set(CaptureRequest.CONTROL_AF_TRIGGER, CameraMetadata.CONTROL_AF_TRIGGER_START)
            session.capture(builder.build(), null, handler)
            builder.set(CaptureRequest.CONTROL_AF_TRIGGER, CameraMetadata.CONTROL_AF_TRIGGER_IDLE)
            session.setRepeatingRequest(builder.build(), null, handler)
        }
    }

    private fun playScanBeep(success: Boolean) {
        audioExecutor.execute {
            runCatching {
                val sampleRate = 44100
                val pcm = if (success) {
                    synthesizeTone(sampleRate, freqHz = 2400.0, durationMs = 120, gain = 0.72)
                } else {
                    val t1 = synthesizeTone(sampleRate, freqHz = 420.0, durationMs = 100, gain = 0.70)
                    val gap = ShortArray((sampleRate * 0.06).toInt())
                    val t2 = synthesizeTone(sampleRate, freqHz = 320.0, durationMs = 130, gain = 0.70)
                    t1 + gap + t2
                }
                val track = AudioTrack.Builder()
                    .setAudioAttributes(
                        AudioAttributes.Builder()
                            .setUsage(AudioAttributes.USAGE_MEDIA)
                            .setContentType(AudioAttributes.CONTENT_TYPE_SONIFICATION)
                            .build(),
                    )
                    .setAudioFormat(
                        AudioFormat.Builder()
                            .setEncoding(AudioFormat.ENCODING_PCM_16BIT)
                            .setSampleRate(sampleRate)
                            .setChannelMask(AudioFormat.CHANNEL_OUT_MONO)
                            .build(),
                    )
                    .setBufferSizeInBytes(pcm.size * 2)
                    .setTransferMode(AudioTrack.MODE_STATIC)
                    .build()
                try {
                    track.write(pcm, 0, pcm.size)
                    track.play()
                    Thread.sleep((pcm.size * 1000L / sampleRate) + 40L)
                } finally {
                    runCatching { track.stop() }
                    track.release()
                }
            }
        }
    }

    private fun synthesizeTone(sampleRate: Int, freqHz: Double, durationMs: Int, gain: Double): ShortArray {
        val count = (sampleRate * (durationMs / 1000.0)).toInt().coerceAtLeast(1)
        val fadeSamples = (sampleRate * 0.008).toInt().coerceAtLeast(1)
        val out = ShortArray(count)
        for (i in 0 until count) {
            val env = when {
                i < fadeSamples -> i.toDouble() / fadeSamples
                i > count - fadeSamples -> (count - i).toDouble() / fadeSamples
                else -> 1.0
            }.coerceIn(0.0, 1.0)
            val wave = sin(2.0 * PI * freqHz * i / sampleRate)
            out[i] = (wave * gain * env * Short.MAX_VALUE).toInt().coerceIn(Short.MIN_VALUE.toInt(), Short.MAX_VALUE.toInt()).toShort()
        }
        return out
    }

    private fun chooseScanSize(choices: Array<Size>?): Size {
        val list = choices?.toList().orEmpty()
        return list.filter { it.width in 960..1440 && it.height in 540..1080 }
            .minByOrNull { kotlin.math.abs(it.width - 1280) + kotlin.math.abs(it.height - 720) }
            ?: chooseSize(choices, 1280, 960)
    }

    private fun chooseSize(choices: Array<Size>?, targetW: Int, targetH: Int): Size {
        val list = choices?.toList().orEmpty()
        return list.filter { it.width <= targetW && it.height <= targetH }.maxByOrNull { it.width * it.height }
            ?: list.minByOrNull { it.width * it.height }
            ?: Size(targetW, targetH)
    }

    private fun stopCamera() {
        uiHandler.removeCallbacks(scanTimeoutRunnable)
        uiHandler.removeCallbacks(resetReticleRunnable)
        scanArmed.set(false)
        cameraActive = false
        torchEnabled = false
        hasFlash = false
        flashBtn?.rename("Flash", R.drawable.ic_sun)
        previewRequestBuilder = null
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
