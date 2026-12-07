package id.tsa.hris

import android.os.SystemClock
import org.json.JSONObject
import java.time.LocalDate

/** Payslips open for a few minutes after the birth date is typed; the key lives only in memory. */
object PayslipLock {
    private const val HEADER = "X-Payslip-Key"
    private var until = 0L

    fun isOpen(app: MainActivity): Boolean = app.api.headers.containsKey(HEADER) && SystemClock.elapsedRealtime() < until

    fun open(app: MainActivity, key: String, seconds: Int) {
        app.api.headers[HEADER] = key
        until = SystemClock.elapsedRealtime() + (seconds - 15) * 1000L
    }

    fun close(app: MainActivity) {
        app.api.headers.remove(HEADER)
        until = 0L
    }
}

class PayslipsScreen(app: MainActivity) : Screen(app, "Slip gaji") {
    override fun load() {
        if (!PayslipLock.isOpen(app)) {
            PayslipLock.close(app)
            redraw { askBirthDate() }
            return
        }
        list()
    }

    /** The lock: the employee types their birth date, as HR recorded it, to see their pay. */
    private fun askBirthDate() {
        val birth = DateField(app, "birth_date", "Tanggal lahir", latest = LocalDate.now())
        lateinit var send: ActionButton
        send = app.button("Buka slip gaji", ButtonKind.PRIMARY, R.drawable.ic_key) {
            val date = birth.date ?: return@button app.toast("Pilih tanggal lahir Anda.")
            send.busy("Memeriksa…")
            app.background({ app.api.post("/payslips/unlock", mapOf("birth_date" to date.toString())) }) { result ->
                send.busy(null)
                result.onSuccess {
                    PayslipLock.open(app, it.text("key") ?: "", it.optInt("expires_in", 600))
                    restart()
                }.onFailure { app.toast(it.message ?: "") }
            }
        }
        content.put(app.panel {
            head("Slip gaji terkunci")
            put(app.column {
                pad(16, 14)
                put(app.label("Masukkan tanggal lahir Anda untuk membuka slip gaji. Slip terkunci lagi setelah 10 menit.", 14f, color = R.color.muted))
                put(birth, top = 12)
                put(send, top = 14)
            })
        }, top = 4)
    }

    private fun list() = fetch("/payslips") { data ->
        val slips = data.objects("data")
        content.put(app.panel {
            if (slips.isEmpty()) {
                put(empty("Belum ada slip gaji. Slip muncul di sini setelah gaji dibayar."))
            }
            slips.forEachIndexed { index, slip ->
                if (index > 0) {
                    line()
                }
                put(app.item(slip.text("title") ?: "", slip.text("paid_on")?.let { "Dibayar $it" }, rupiah(slip.optDouble("net"))) {
                    app.show(PayslipScreen(app, slip.getInt("id"), slip.text("title") ?: ""))
                })
            }
        })
    }
}

class PayslipScreen(app: MainActivity, private val id: Int, month: String) : Screen(app, "Slip gaji $month") {
    override fun load() = fetch("/payslips/$id") { draw(it.getJSONObject("data")) }

    private fun draw(slip: JSONObject) {
        content.put(app.label("Gaji yang diterima", 13.5f, color = R.color.muted))
        content.put(app.label(rupiah(slip.optDouble("net")), 28f, Weight.BOLD))
        content.put(app.label(listOfNotNull(slip.text("paid_on")?.let { "Dibayar $it" }, slip.text("bank")?.ifBlank { null }).joinToString(" ke "), 13.5f, color = R.color.muted), top = 2)

        amounts("Penghasilan", slip.objects("earnings"), "Jumlah penghasilan", slip.optDouble("gross"))
        amounts("Potongan", slip.objects("deductions"), "Jumlah potongan", slip.optDouble("deducted"))
        slip.text("tax_note")?.let { content.put(app.label(it, 13f, color = R.color.muted), top = 8) }
        amounts("Dibayar perusahaan untuk Anda", slip.objects("employer"), null, 0.0)

        content.put(app.panel {
            head("Data pada slip")
            pad(1, 5)
            listOf(
                "Nama" to slip.text("name"), "Nomor karyawan" to slip.text("employee_number"), "Jabatan" to slip.text("job_title"), "Unit" to slip.text("unit"),
                "Status PTKP" to slip.text("tax_status"), "Hari dibayar" to "${number(slip.optDouble("paid_days"))} dari ${slip.optInt("full_days")} hari",
            ).filter { !it.second.isNullOrBlank() }.forEach { (name, value) -> put(app.fact(name, value!!)) }
        }, top = 16)
    }

    private fun amounts(title: String, lines: List<JSONObject>, total: String?, sum: Double) {
        if (lines.isEmpty() && total == null) {
            return
        }
        content.put(app.panel {
            head(title)
            put(app.column {
                pad(0, 5)
                if (lines.isEmpty()) {
                    put(app.fact("Tidak ada", rupiah(0.0)))
                }
                lines.forEach { put(app.fact(it.text("label") ?: "", rupiah(it.optDouble("amount")), nameShare = 1.45f)) }
            })
            if (total != null) {
                line()
                put(app.fact(total, rupiah(sum), strong = true, nameShare = 1.45f))
            }
        }, top = 16)
    }
}
