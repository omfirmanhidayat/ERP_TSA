package id.tsa.hris

import android.text.InputType
import android.view.View
import android.view.inputmethod.EditorInfo
import org.json.JSONObject

private fun assetColor(status: String?): Int = when (status) {
    "available" -> R.color.fiber_dark
    "assigned" -> R.color.ok
    "maintenance", "in_transit", "loaned" -> R.color.amber_ink
    "lost" -> R.color.danger
    else -> R.color.muted
}

/**
 * The Aset tab. Warehouse, Finance and admins see where the assets are; everyone with an
 * employee record also sees what they hold and can ask for more.
 */
class AssetsScreen(app: MainActivity) : Screen(app, "Aset") {
    private var animate = true

    override fun load() {
        val profile = app.session.profile ?: return
        if (profile.seesAssets) {
            fetch("/asset-overview") { overview(it, profile) }
        } else {
            fetch("/assets") { mine(it) }
        }
    }

    private fun overview(data: JSONObject, profile: Profile) {
        val statuses = data.objects("statuses").associateBy { it.text("key") }
        val count = { key: String -> statuses[key]?.optInt("count") ?: 0 }
        val requests = data.optJSONObject("requests")
        val pending = requests?.optInt("pending") ?: 0
        val ready = requests?.optInt("waiting") ?: 0
        fun register(status: String?): (() -> Unit)? =
            if (profile.seesAssetRegister) ({ app.show(AssetListScreen(app, status)) }) else null
        content.put(app.stats(listOfNotNull(
            Stat("Aset dimiliki", R.drawable.ic_tag, data.optDouble("total"), "unit", "Nilai buku ${data.text("book_value")}", register("held")),
            Stat("Tersedia", R.drawable.ic_box, count("available").toDouble(), "unit", "Siap diserahkan", register("available")),
            Stat("Dipakai karyawan", R.drawable.ic_users, count("assigned").toDouble(), "unit", "Sedang dipegang", register("assigned")),
            Stat("Permintaan", R.drawable.ic_inbox, (pending + ready).toDouble(), null, "$pending perlu disetujui") { app.show(AssetRequestsScreen(app)) }.takeIf { profile.seesAssetRequests },
        ), animate))
        animate = false

        val shortcuts = listOfNotNull(
            if (profile.seesAssetRegister) app.item("Cari aset", "Nomor aset, nomor seri, barang, atau pemakai",
                lead = app.icon(R.drawable.ic_search, R.color.fiber), action = register("held")) else null,
            if (profile.seesAssetRequests) app.item("Permintaan aset", if (pending + ready == 0) "Tidak ada yang menunggu" else "$pending menunggu persetujuan, $ready siap diserahkan",
                lead = app.icon(R.drawable.ic_inbox, if (pending > 0) R.color.status_late else R.color.muted)) { app.show(AssetRequestsScreen(app)) } else null,
            if (profile.seesOwnAssets) app.item("Aset saya", "Barang yang Anda pegang", lead = app.icon(R.drawable.ic_user, R.color.muted)) { app.show(MyAssetsScreen(app)) } else null,
        )
        if (shortcuts.isNotEmpty()) content.put(app.panel {
            shortcuts.forEachIndexed { index, item ->
                if (index > 0) line()
                put(item)
            }
        }, top = 10)

        content.put(app.panel {
            head("Status semua unit")
            data.objects("statuses").forEachIndexed { index, status ->
                if (index > 0) {
                    line()
                }
                val key = status.text("key")
                put(app.item(status.text("label") ?: "", value = status.optInt("count").toString(), valueColor = assetColor(key), action = register(key)))
            }
        }, top = 10)

        val available = data.objects("available")
        content.put(app.panel {
            head("Aset tersedia", "${available.sumOf { it.optInt("count") }} unit")
            if (available.isEmpty()) {
                put(empty("Tidak ada aset yang tersedia di gudang atau cabang."))
            }
            available.forEachIndexed { index, item ->
                if (index > 0) {
                    line()
                }
                val short = item.optInt("count") < item.optInt("min_stock")
                put(app.item(item.text("item") ?: "", listOfNotNull(item.text("category"), item.text("branches")).joinToString(" · "),
                    item.optInt("count").toString(), if (short) R.color.danger else R.color.ink, if (item.optInt("min_stock") > 0) "min. ${item.optInt("min_stock")}" else null))
            }
        }, top = 10)

        content.put(app.panel {
            head("Per cabang")
            data.objects("branches").forEachIndexed { index, branch ->
                if (index > 0) {
                    line()
                }
                put(app.item(branch.text("name") ?: "", if (branch.optBoolean("warehouse")) "Gudang" else null, "${branch.optInt("held")} unit", valueDetail = "${branch.optInt("available")} tersedia"))
            }
        }, top = 10)
        if (profile.managesAssets) {
            content.put(app.label("Mencatat aset masuk, keluar, dan serah terima dilakukan di web.", 13f, color = R.color.muted), top = 12)
        }
        content.rise()
    }

    private fun mine(data: JSONObject) = drawMine(app, content, data) { empty(it) }
}

/** What the employee holds, with a button to ask for more. */
class MyAssetsScreen(app: MainActivity) : Screen(app, "Aset saya") {
    override fun load() = fetch("/assets") { drawMine(app, content, it) { message -> empty(message) } }
}

private fun drawMine(app: MainActivity, content: android.widget.LinearLayout, data: JSONObject, empty: (String) -> View) {
    val held = data.objects("data")
    content.put(app.panel {
        head("Sedang Anda pegang", "${held.size} unit")
        if (held.isEmpty()) {
            put(empty("Belum ada aset perusahaan yang diserahkan kepada Anda."))
        }
        held.forEachIndexed { index, asset ->
            if (index > 0) {
                line()
            }
            put(app.item(asset.text("name") ?: "", listOfNotNull(asset.text("tag"), asset.text("model")?.ifBlank { null }).joinToString(" · "),
                asset.text("condition"), if (asset.text("condition") == "Baik") R.color.ok else R.color.amber_ink, asset.text("since")?.let { "sejak $it" }))
        }
    })
    if (app.session.profile?.requestsOwnAssets == true) {
        content.put(app.button("Minta barang ke gudang", ButtonKind.PRIMARY, R.drawable.ic_plus) { app.show(AssetRequestForm(app)) }, top = 12)
        content.put(app.label("Permintaan diputuskan bagian gudang. Statusnya ada di Pengajuan.", 13f, color = R.color.muted), top = 8)
    }
}

/** Every unit, searchable, filtered by status. */
class AssetListScreen(app: MainActivity, private var status: String?) : Screen(app, "Daftar aset") {
    private val filters = listOf("held" to "Semua", "available" to "Tersedia", "assigned" to "Dipakai", "maintenance" to "Diperbaiki", "in_transit" to "Mutasi", "lost" to "Hilang", "disposed" to "Dihapus")
    private val search = TextField(app, "q", "Cari", type = InputType.TYPE_CLASS_TEXT).apply {
        lead(R.drawable.ic_search)
        input.hint = "Nomor aset, seri, barang, pemakai"
        input.imeOptions = EditorInfo.IME_ACTION_SEARCH
        input.setOnEditorActionListener { _, _, _ ->
            restart()
            true
        }
    }
    private val rows = mutableListOf<JSONObject>()
    private var page = 1
    private var next: Int? = null
    private var total = 0

    override fun load() {
        page = 1
        rows.clear()
        more()
    }

    private fun more() {
        val query = listOfNotNull(
            status?.let { "status=$it" }, search.value?.let { "q=" + java.net.URLEncoder.encode(it, "UTF-8") }, "page=$page",
        ).joinToString("&")
        fetch("/asset-list?$query") { data ->
            rows += data.objects("data")
            next = data.optInt("next_page").takeIf { !data.isNull("next_page") }
            total = data.optInt("total")
            draw()
        }
    }

    private fun draw() {
        content.put(search, bottom = 4)
        content.put(app.tabs(filters.map { it.second }, filters.indexOfFirst { it.first == status }.coerceAtLeast(0)) {
            status = filters[it].first
            restart()
        }, bottom = 8)
        content.put(app.panel {
            head("$total unit")
            if (rows.isEmpty()) {
                put(empty("Tidak ada aset yang cocok."))
            }
            rows.forEachIndexed { index, asset ->
                if (index > 0) {
                    line()
                }
                put(app.item(asset.text("name") ?: "", listOfNotNull(asset.text("tag"), asset.text("holder") ?: asset.text("branch")).joinToString(" · "),
                    asset.text("status_label"), assetColor(asset.text("status")), asset.text("book_value")) { app.show(AssetDetailScreen(app, asset.optInt("id"), asset.text("tag") ?: "Aset")) })
            }
        })
        next?.let { following ->
            content.put(app.button("Muat lagi") {
                page = following
                more()
            }, top = 10)
        }
    }
}

/** One unit: where it is, who holds it, what it is worth, and what happened to it. */
class AssetDetailScreen(app: MainActivity, private val id: Int, tag: String) : Screen(app, tag) {
    override fun load() = fetch("/asset-list/$id") { answer ->
        val asset = answer.getJSONObject("data")
        content.put(app.label(asset.text("name") ?: "", 18f, Weight.BOLD))
        content.put(app.label(asset.text("status_label") ?: "", 13.5f, Weight.SEMIBOLD, assetColor(asset.text("status"))), top = 2)
        content.put(app.panel {
            head("Rincian")
            pad(1, 5)
            asset.optJSONArray("facts")?.let { facts ->
                for (index in 0 until facts.length()) {
                    val fact = facts.getJSONArray(index)
                    put(app.fact(fact.getString(0), fact.getString(1)))
                }
            }
        }, top = 12)
        val history = asset.objects("history")
        content.put(app.panel {
            head("Riwayat")
            if (history.isEmpty()) {
                put(empty("Belum ada transaksi."))
            }
            history.forEachIndexed { index, line ->
                if (index > 0) {
                    line()
                }
                put(app.item(line.text("type") ?: "", line.text("reason"), line.text("date"), valueDetail = line.text("number")))
            }
        }, top = 10)
    }
}

/** Employees' requests for equipment. Deciding happens in Persetujuan, handing over on the web. */
class AssetRequestsScreen(app: MainActivity) : Screen(app, "Permintaan aset") {
    override fun load() = fetch("/asset-requests") { data ->
        val rows = data.objects("data")
        content.put(app.panel {
            head("Permintaan terbaru", "${rows.size}")
            if (rows.isEmpty()) {
                put(empty("Belum ada permintaan aset."))
            }
            rows.forEachIndexed { index, row ->
                if (index > 0) {
                    line()
                }
                val color = when (row.text("status")) {
                    "pending" -> R.color.amber_ink
                    "approved" -> R.color.fiber_dark
                    "fulfilled" -> R.color.ok
                    "rejected" -> R.color.danger
                    else -> R.color.muted
                }
                val action: (() -> Unit)? = if (row.text("status") == "pending") ({ app.visit(Tab.APPROVALS) { ApprovalsScreen(app) } }) else null
                put(app.item("${row.optInt("quantity")} × ${row.text("item")}", "${row.text("employee")} · ${row.text("submitted")}" + (row.text("needed_by")?.let { " · perlu $it" } ?: ""),
                    row.text("status_label"), color, "stok ${row.optInt("available")}", action = action))
            }
        })
        content.put(app.label("Yang sudah disetujui diserahkan lewat web: Aset > Serah terima karyawan.", 13f, color = R.color.muted), top = 10)
    }
}
