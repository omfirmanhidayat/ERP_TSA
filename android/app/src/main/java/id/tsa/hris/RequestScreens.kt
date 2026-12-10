package id.tsa.hris

import android.text.InputType
import android.view.View
import org.json.JSONObject
import java.time.LocalDate
import kotlin.math.ceil

enum class RequestType(val key: String, val label: String, val icon: Int, val path: String) {
    LEAVE("leave", "Cuti", R.drawable.ic_calendar, "/leave-requests"),
    PERMIT("permit", "Izin", R.drawable.ic_door, "/permit-requests"),
    CASH_ADVANCE("cash_advance", "Kasbon", R.drawable.ic_wallet, "/cash-advance-requests"),
    OVERTIME("overtime", "Lembur", R.drawable.ic_moon, "/overtime-requests"),
    ASSET("asset", "Aset", R.drawable.ic_box, "/asset-requests"),
}

fun requestStatus(status: String?): Pair<String, Int> = when (status) {
    "pending" -> "Menunggu" to R.color.amber_ink
    "approved" -> "Disetujui" to R.color.ok
    "fulfilled" -> "Diserahkan" to R.color.ok
    "rejected" -> "Ditolak" to R.color.danger
    "cancelled" -> "Dibatalkan" to R.color.muted
    else -> (status ?: "") to R.color.muted
}

private fun layerState(state: String?): Pair<String, Int> = when (state) {
    "approved" -> "Menyetujui" to R.color.ok
    "rejected" -> "Menolak" to R.color.danger
    "waiting" -> "Menunggu" to R.color.amber_ink
    "next" -> "Berikutnya" to R.color.muted
    else -> "Dilewati" to R.color.muted
}

fun MainActivity.requestShortcuts(): View = shortcuts(RequestType.entries
    .filter { it != RequestType.ASSET || session.profile?.requestsOwnAssets == true }
    .map { type -> Triple(type.label, type.icon) { show(requestForm(type)) } })

fun MainActivity.requestForm(type: RequestType): Screen = when (type) {
    RequestType.LEAVE -> LeaveForm(this)
    RequestType.PERMIT -> PermitForm(this)
    RequestType.CASH_ADVANCE -> CashAdvanceForm(this)
    RequestType.OVERTIME -> OvertimeForm(this)
    RequestType.ASSET -> AssetRequestForm(this)
}

/** The employee's own requests with what is left of their leave. */
class RequestsScreen(app: MainActivity) : Screen(app, "Pengajuan") {
    private var type = 0
    private var answer: JSONObject? = null

    override fun load() = fetch("/requests") {
        answer = it
        draw(it)
    }

    private fun draw(data: JSONObject) {
        content.put(app.panel {
            head("Ajukan")
            put(app.requestShortcuts())
        })
        val balances = data.objects("leave_balances")
        val owed = data.optDouble("cash_advance_left", 0.0)
        if (balances.isNotEmpty() || owed > 0) {
            content.put(app.panel {
                head("Sisa tahun ini")
                pad(1, 5)
                balances.forEach {
                    val pending = it.optDouble("pending")
                    put(app.fact(it.text("name") ?: "", "${number(it.optDouble("left").coerceAtLeast(0.0))} dari ${it.optInt("quota")} hari" + if (pending > 0) ", ${number(pending)} menunggu" else ""))
                }
                if (owed > 0) {
                    put(app.fact("Kasbon belum lunas", rupiah(owed)))
                }
            }, top = 12)
        }
        val rows = data.objects("data").filter { type == 0 || it.text("type") == RequestType.entries[type - 1].key }
        content.put(app.panel {
            put(app.tabs(listOf("Semua") + RequestType.entries.map { it.label }, type) {
                type = it
                answer?.let { known -> redraw { draw(known) } }
            })
            line()
            if (rows.isEmpty()) {
                put(empty(if (type == 0) "Belum ada pengajuan." else "Belum ada pengajuan ${RequestType.entries[type - 1].label.lowercase()}."))
            }
            rows.forEachIndexed { index, row ->
                if (index > 0) {
                    line()
                }
                val (status, color) = requestStatus(row.text("status"))
                put(app.item(row.text("title") ?: "", row.text("detail"), status, color) { app.show(RequestScreen(app, row)) })
            }
        }, top = 12)
    }
}

class RequestScreen(app: MainActivity, private val row: JSONObject) : Screen(app, row.text("label") ?: "Pengajuan") {
    override val refreshable = false

    override fun load() = redraw {
        val (status, color) = requestStatus(row.text("status"))
        content.put(app.label(row.text("title") ?: "", 17f, Weight.BOLD))
        content.put(app.label(row.text("detail") ?: ""), top = 3)
        content.put(app.label(status + (row.text("waiting_for")?.let { " keputusan $it" } ?: ""), 14f, Weight.SEMIBOLD, color), top = 6)
        content.put(app.panel {
            pad(1, 5)
            put(app.fact("Diajukan", row.text("submitted_at") ?: ""))
            row.objects("facts").forEach { put(app.fact(it.text("label") ?: "", it.text("value") ?: "", strong = it.text("label") == "Diterima")) }
            put(app.fact("Alasan", row.text("reason")?.ifBlank { null } ?: "–"))
            row.text("pay")?.let { put(app.fact("Gaji", it)) }
        }, top = 12)
        val trail = row.objects("trail")
        if (trail.isNotEmpty()) {
            content.put(app.panel {
                head("Persetujuan", if (trail.size > 1) "${trail.size} lapis" else null)
                trail.forEachIndexed { index, layer ->
                    if (index > 0) {
                        line()
                    }
                    val (state, ink) = layerState(layer.text("state"))
                    put(app.item(layer.text("who") ?: "", listOfNotNull(layer.text("label").takeIf { it != layer.text("who") }, layer.text("note")).joinToString("\n"), state, ink, layer.text("at")))
                }
            }, top = 12)
        }
        if (row.text("status") == "pending" && (row.text("type") != RequestType.ASSET.key || app.session.profile?.requestsOwnAssets == true)) {
            lateinit var cancel: ActionButton
            cancel = app.button("Batalkan pengajuan", ButtonKind.DANGER) {
                confirm("Batalkan pengajuan ini?", "Penyetuju tidak akan melihatnya lagi. Anda bisa mengajukan yang baru.", "Batalkan pengajuan") { withdraw(cancel) }
            }
            content.put(cancel, top = 16)
        }
    }

    private fun withdraw(button: ActionButton) {
        button.busy("Membatalkan…")
        app.background({ app.api.delete("/requests/${row.text("type")}/${row.optInt("id")}") }) { result ->
            button.busy(null)
            result.onSuccess {
                app.toast(it.text("message") ?: "Pengajuan dibatalkan.")
                app.back()
            }.onFailure { app.toast(it.message ?: "") }
        }
    }
}

abstract class RequestForm(app: MainActivity, protected val type: RequestType) : FormScreen(app, "Ajukan ${type.label.lowercase()}", "Kirim pengajuan") {
    protected val reason = TextField(app, "reason", "Alasan", lines = 3)

    protected open val attachment: FileField? = null

    override fun submit(): String {
        val values = fields.filter { it !is FileField }.associate { it.key to it.value } + extra()
        return app.api.post(type.path, values, attachment?.file).text("message") ?: "Pengajuan dikirim."
    }

    protected open fun extra(): Map<String, String?> = emptyMap()

    override fun missing(): Pair<Field, String>? = when {
        reason.value == null -> reason to "Tulis alasannya."
        else -> null
    }
}

class LeaveForm(app: MainActivity) : RequestForm(app, RequestType.LEAVE) {
    private var types: List<JSONObject> = emptyList()
    private lateinit var kind: ChoiceField
    private val starts = DateField(app, "start_date", "Mulai", brief = true) { first -> if (ends.date?.isBefore(first) != false) ends.set(first) }
    private val ends: DateField = DateField(app, "end_date", "Sampai", brief = true).apply { beside = 0.5f }
    override val attachment = FileField(app, "attachment", "Lampiran")

    override fun build() = fetch("/reference-lists") { data ->
        types = data.objects("leave_types")
        val balances = data.objects("leave_balances").associateBy { it.optInt("id") }
        kind = ChoiceField(app, "leave_type_id", "Jenis cuti", types.map { it.optInt("id").toString() to (it.text("name") ?: "") }) { id ->
            kind.hint(balances[id.toInt()]?.let { "Sisa ${number(it.optDouble("left").coerceAtLeast(0.0))} dari ${it.optInt("quota")} hari tahun ini." })
        }
        starts.hint("Hari libur tidak mengurangi jatah cuti.")
        fields += listOf(kind, starts, ends, reason, attachment)
        ready()
    }

    override fun missing(): Pair<Field, String>? = when {
        kind.value == null -> kind to "Pilih jenis cuti."
        starts.date == null -> starts to "Pilih tanggal mulai."
        ends.date == null -> ends to "Pilih tanggal selesai."
        needsFile(types, kind.value) && attachment.file == null -> attachment to "Lampiran wajib untuk jenis cuti ini."
        else -> super.missing()
    }
}

class PermitForm(app: MainActivity) : RequestForm(app, RequestType.PERMIT) {
    private var types: List<JSONObject> = emptyList()
    private lateinit var kind: ChoiceField
    private val startDay = DateField(app, "starts_at", "Mulai", LocalDate.now(), brief = true) { first -> if (endDay.date?.isBefore(first) != false) endDay.set(first) }
    private val startTime = TimeField(app, "start_time", "Jam mulai").apply { beside = 0.4f }
    private val endDay: DateField = DateField(app, "ends_at", "Selesai", LocalDate.now(), brief = true)
    private val endTime = TimeField(app, "end_time", "Jam selesai", opensAt = 16).apply { beside = 0.4f }
    override val attachment = FileField(app, "attachment", "Lampiran")

    override fun build() = fetch("/reference-lists") { data ->
        types = data.objects("permit_types")
        kind = ChoiceField(app, "permit_type_id", "Jenis izin", types.map { it.optInt("id").toString() to (it.text("name") ?: "") }) { id ->
            kind.hint(types.find { it.optInt("id").toString() == id }?.let { type ->
                listOfNotNull(type.text("pay"), if (type.optBoolean("requires_attachment")) "wajib lampiran" else null).joinToString(", ") + "."
            })
        }
        fields += listOf(kind, startDay, startTime, endDay, endTime, reason, attachment)
        ready()
    }

    override fun missing(): Pair<Field, String>? = when {
        kind.value == null -> kind to "Pilih jenis izin."
        startTime.value == null -> startTime to "Pilih jam mulai."
        endTime.value == null -> endTime to "Pilih jam selesai."
        "${endDay.value} ${endTime.value}" <= "${startDay.value} ${startTime.value}" -> endTime to "Jam selesai harus setelah jam mulai."
        needsFile(types, kind.value) && attachment.file == null -> attachment to "Lampiran wajib untuk jenis izin ini."
        else -> super.missing()
    }

    override fun extra() = mapOf("starts_at" to "${startDay.value} ${startTime.value}", "ends_at" to "${endDay.value} ${endTime.value}")
}

class CashAdvanceForm(app: MainActivity) : RequestForm(app, RequestType.CASH_ADVANCE) {
    private var quote = JSONObject()
    private val amount = MoneyField(app, "amount", "Jumlah kasbon") { estimate() }
    private var instalments: ChoiceField? = null
    private val terms = CheckField(app, "terms_accepted", "Persetujuan", "Saya sudah membaca dan menyetujui syarat dan ketentuan kasbon di atas.")
    private val signature = SignatureField(app, "signature", "Tanda tangan")

    override fun build() = fetch("/cash-advance/quote") { data ->
        quote = data
        val most = data.optInt("max_installments", 1)
        if (data.optBoolean("allow_installments") && most > 1) {
            instalments = ChoiceField(app, "repayment_installments", "Dipotong dari gaji", (1..most).map { it.toString() to if (it == 1) "Sekaligus, gajian bulan ini" else "$it kali gajian" }, "1") { estimate() }
        }
        estimate()
        fields += listOfNotNull(amount, instalments, reason, terms, signature)
        ready(cap(data), rules(data))
    }

    private fun cap(data: JSONObject): View = app.panel {
        head("Plafon kasbon", data.text("month"))
        pad(1, 5)
        put(app.fact("Bisa diajukan", rupiah(data.optDouble("available")), strong = true))
        if (data.text("basis") == "prorated") {
            put(app.fact("Dasar", "${data.optInt("paid_days")} dari ${data.optInt("full_days")} hari kerja"))
        } else {
            put(app.fact("Dasar", data.text("basis_label") ?: "Gaji pokok"))
        }
        put(app.fact("Batas", "${number(data.optDouble("percent"))}% dari ${rupiah(data.optDouble("base"))}"))
        if (data.optDouble("outstanding") > 0) {
            put(app.fact("Kasbon berjalan", rupiah(data.optDouble("outstanding"))))
        }
        put(app.fact("Biaya admin", "${number(data.optDouble("fee_percent"))}%, dipotong saat cair"))
    }

    private fun rules(data: JSONObject): View = app.panel {
        head("Syarat dan ketentuan")
        put(app.label(data.text("terms") ?: "", 13f, color = R.color.ink).apply {
            pad(14, 10)
            setLineSpacing(0f, 1.2f)
        })
    }

    private fun estimate() {
        val total = amount.value?.toDouble() ?: 0.0
        val fee = Math.round(total * quote.optDouble("fee_percent", 0.0) / 100).toDouble()
        amount.hint(if (total > 0) "Biaya admin ${rupiah(fee)}, diterima ${rupiah(total - fee)}." else "Paling sedikit ${rupiah(quote.optDouble("minimum", 0.0))}.")
        val count = instalments?.value?.toInt() ?: 1
        instalments?.hint(if (total > 0 && count > 1) "Kira-kira ${rupiah(ceil(total / count / 1000) * 1000)} setiap gajian." else null)
    }

    override fun submit(): String {
        val values = fields.filter { it !is SignatureField }.associate { it.key to it.value }
        return app.api.post(type.path, values, signature.file).text("message") ?: "Pengajuan dikirim."
    }

    override fun missing(): Pair<Field, String>? {
        val total = amount.value?.toDouble()
        return when {
            total == null -> amount to "Isi jumlah kasbon."
            total > quote.optDouble("available", Double.MAX_VALUE) -> amount to "Melebihi plafon ${rupiah(quote.optDouble("available"))}."
            total < quote.optDouble("minimum", 0.0) -> amount to "Paling sedikit ${rupiah(quote.optDouble("minimum"))}."
            reason.value == null -> reason to "Tulis keperluannya."
            terms.value == null -> terms to "Centang persetujuan syarat dan ketentuan."
            signature.value == null -> signature to "Tanda tangan dulu di kotak ini."
            else -> null
        }
    }
}

/** Ask the warehouse for equipment. Also lists what the employee already holds. */
class AssetRequestForm(app: MainActivity) : RequestForm(app, RequestType.ASSET) {
    private lateinit var item: ChoiceField
    private val quantity = TextField(app, "quantity", "Jumlah", type = InputType.TYPE_CLASS_NUMBER).apply {
        input.setText("1")
        beside = 0.35f
    }
    private val needed = DateField(app, "needed_by", "Dibutuhkan", earliest = LocalDate.now(), brief = true)

    override fun build() = fetch("/assets") { data ->
        item = ChoiceField(app, "asset_item_id", "Barang", data.objects("items").map { it.optInt("id").toString() to "${it.text("name")} · ${it.text("category")}" })
        needed.hint("Boleh dikosongkan.")
        reason.hint("Ceritakan untuk apa barang ini dipakai.")
        fields += listOf(item, quantity, needed, reason)
        val held = data.objects("data")
        ready(app.panel {
            head("Sedang Anda pegang", "${held.size} unit")
            if (held.isEmpty()) {
                put(empty("Belum ada aset perusahaan yang diserahkan kepada Anda."))
            }
            held.forEachIndexed { index, asset ->
                if (index > 0) {
                    line()
                }
                put(app.item(asset.text("name") ?: "", listOfNotNull(asset.text("tag"), asset.text("model")?.ifBlank { null }).joinToString(" · "), asset.text("condition"), if (asset.text("condition") == "Baik") R.color.ok else R.color.amber_ink, asset.text("since")?.let { "sejak $it" }))
            }
        })
    }

    override fun missing(): Pair<Field, String>? = when {
        item.value == null -> item to "Pilih barang yang diminta."
        (quantity.value?.toIntOrNull() ?: 0) !in 1..20 -> quantity to "Isi 1 sampai 20."
        else -> super.missing()
    }
}

class OvertimeForm(app: MainActivity) : RequestForm(app, RequestType.OVERTIME) {
    private val day = DateField(app, "work_date", "Tanggal lembur", LocalDate.now())
    private val hours = TextField(app, "hours", "Lama lembur (jam)", "Paling lama 4 jam di hari kerja. Setengah jam ditulis 0,5.", type = InputType.TYPE_CLASS_NUMBER or InputType.TYPE_NUMBER_FLAG_DECIMAL).apply {
        input.keyListener = android.text.method.DigitsKeyListener.getInstance("0123456789,.")
    }

    override fun build() {
        fields += listOf(day, hours, reason)
        ready()
    }

    override fun extra() = mapOf("hours" to hours.value?.replace(',', '.'))

    override fun missing(): Pair<Field, String>? = if (hours.value?.replace(',', '.')?.toDoubleOrNull() == null) hours to "Isi lama lembur, misalnya 2,5." else super.missing()
}

private fun needsFile(types: List<JSONObject>, id: String?): Boolean = types.any { it.optInt("id").toString() == id && it.optBoolean("requires_attachment") }
