package id.tsa.hris

import org.json.JSONObject

class PayslipsScreen(app: MainActivity) : Screen(app, "Slip gaji") {
    override fun load() = fetch("/payslips") { data ->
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
