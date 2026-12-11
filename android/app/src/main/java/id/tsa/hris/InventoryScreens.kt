package id.tsa.hris

import android.text.InputType
import android.view.Gravity
import android.view.View
import android.widget.LinearLayout
import org.json.JSONArray
import org.json.JSONObject
import java.time.LocalDate

private fun mrStatus(status: String?): Pair<String, Int> = when (status) {
    "pending" -> "Menunggu" to R.color.amber_ink
    "approved" -> "Disetujui" to R.color.ok
    "fulfilled" -> "Sudah Diserahkan" to R.color.ok
    "rejected" -> "Ditolak" to R.color.danger
    else -> (status ?: "") to R.color.muted
}

private fun mrStepStatus(status: String?): Pair<String, Int> = when (status) {
    "approved" -> "Menyetujui" to R.color.ok
    "rejected" -> "Menolak" to R.color.danger
    "pending" -> "Menunggu" to R.color.amber_ink
    else -> "Dilewati" to R.color.muted
}

/** Technician & approver screen for Material Requests connected to Inventory backend. */
class MaterialRequestsScreen(app: MainActivity) : Screen(app, "Permintaan Barang") {
    private var tab = 0
    private var answer: JSONObject? = null

    override fun load() = fetch("/inventory/requests") {
        answer = it
        draw(it)
    }

    private fun draw(data: JSONObject) {
        if (data.optBoolean("can_create", app.session.profile?.createsInventoryRequests == true)) {
            content.put(app.button("+ Ajukan Permintaan Barang", ButtonKind.PRIMARY, R.drawable.ic_plus) {
                app.show(MaterialRequestForm(app))
            }, bottom = 12)
        }

        val mine = data.objects("mine")
        val approvals = data.objects("approvals")
        val showApprovalTab = data.optBoolean("can_approve", app.session.profile?.approvesInventoryRequests == true) || approvals.isNotEmpty()
        val tabNames = if (showApprovalTab) {
            listOf("Permintaan Saya", "Persetujuan" + if (approvals.isNotEmpty()) " (${approvals.size})" else "")
        } else {
            listOf("Permintaan Saya")
        }
        tab = tab.coerceIn(0, tabNames.lastIndex)

        val rows = if (tab == 1 && showApprovalTab) approvals else mine
        content.put(app.panel {
            if (tabNames.size > 1) {
                put(app.tabs(tabNames, tab) {
                    tab = it
                    answer?.let { cached -> redraw { draw(cached) } }
                })
                line()
            } else {
                head("Riwayat Permintaan Barang")
            }
            if (rows.isEmpty()) {
                put(empty(if (tab == 1) "Tidak ada permintaan yang menunggu persetujuan Anda." else "Belum ada permintaan barang."))
            }
            rows.forEachIndexed { index, row ->
                if (index > 0) {
                    line()
                }
                val itemSummary = row.objects("items").joinToString(", ") {
                    "${it.text("name") ?: ""} (${number(it.optDouble("quantity"))} ${it.text("uom") ?: ""})"
                }
                val subtitle = listOfNotNull(
                    row.text("request_date_label"),
                    row.text("project")?.takeIf { it.isNotBlank() },
                    itemSummary.takeIf { it.isNotBlank() },
                ).joinToString(" · ")
                val (statusLabel, color) = mrStatus(row.text("status"))
                put(app.item(row.text("document_number") ?: "MR", subtitle, statusLabel, color) {
                    app.show(MaterialRequestDetailScreen(app, row))
                })
            }
        })
    }
}

class MaterialRequestDetailScreen(app: MainActivity, private val row: JSONObject) : Screen(app, row.text("document_number") ?: "Detail Permintaan") {
    override val refreshable = false

    override fun load() = redraw {
        val (statusLabel, color) = mrStatus(row.text("status"))
        content.put(app.label(row.text("document_number") ?: "", 18f, Weight.BOLD))
        content.put(app.label(statusLabel, 14f, Weight.SEMIBOLD, color), top = 4)

        content.put(app.panel {
            head("Informasi Permintaan")
            pad(1, 5)
            put(app.fact("Tanggal", row.text("request_date_label") ?: "–"))
            put(app.fact("Pemohon", row.text("requester") ?: "–"))
            row.text("warehouse")?.let { put(app.fact("Gudang", it)) }
            row.text("project")?.let { put(app.fact("Project", it)) }
            row.text("needed_date")?.let { put(app.fact("Dibutuhkan", it)) }
            put(app.fact("Keperluan", row.text("notes")?.ifBlank { null } ?: "–"))
        }, top = 12)

        val items = row.objects("items")
        content.put(app.panel {
            head("Daftar Barang", "${items.size} item")
            items.forEachIndexed { index, item ->
                if (index > 0) line()
                val reqQty = number(item.optDouble("quantity"))
                val fulQty = item.optDouble("fulfilled_quantity", 0.0)
                val uom = item.text("uom") ?: ""
                val right = if (fulQty > 0) "$reqQty $uom (Keluar: ${number(fulQty)})" else "$reqQty $uom"
                put(app.fact("${item.text("code") ?: ""} · ${item.text("name") ?: ""}", right, strong = true))
            }
        }, top = 12)

        val approvals = row.objects("approvals")
        if (approvals.isNotEmpty()) {
            content.put(app.panel {
                head("Alur Persetujuan", "${approvals.size} tahap")
                approvals.forEachIndexed { index, step ->
                    if (index > 0) line()
                    val (state, ink) = mrStepStatus(step.text("status"))
                    val who = "Tahap ${step.optInt("level")} (${step.text("role_name") ?: ""})"
                    val detail = listOfNotNull(step.text("approver"), step.text("notes")).joinToString(" · ")
                    put(app.item(who, detail.ifBlank { null }, state, ink, step.text("decided_at")))
                }
            }, top = 12)
        }

        if (row.optBoolean("can_approve")) {
            val notes = TextField(app, "notes", "Catatan persetujuan (opsional)", lines = 2)
            content.put(notes, top = 14)

            lateinit var approveBtn: ActionButton
            lateinit var rejectBtn: ActionButton
            approveBtn = app.button("Setujui Tahap ${row.optInt("current_level", 1)}", ButtonKind.PRIMARY) {
                decide("approve", notes.value, approveBtn, rejectBtn)
            }
            rejectBtn = app.button("Tolak Permintaan", ButtonKind.DANGER) {
                confirm("Tolak permintaan ini?", "Teknisi pemohon akan menerima notifikasi penolakan.", "Tolak") {
                    decide("reject", notes.value, rejectBtn, approveBtn)
                }
            }
            content.put(app.row {
                put(approveBtn, 0, weight = 1f)
                put(rejectBtn, 0, weight = 1f, start = 10)
            }, top = 12)
        }
    }

    private fun decide(decision: String, notes: String?, active: ActionButton, other: ActionButton) {
        active.busy("Memproses…")
        other.isEnabled = false
        val body = mutableMapOf<String, Any?>("decision" to decision)
        if (!notes.isNullOrBlank()) {
            body["notes"] = notes
        }
        app.background({ app.api.post("/inventory/requests/${row.optInt("id")}/approve", body) }) { result ->
            active.busy(null)
            other.isEnabled = true
            result.onSuccess {
                app.toast(it.text("message") ?: "Keputusan disimpan.")
                app.refreshProfile()
                app.back()
            }.onFailure {
                app.toast(it.message ?: "Gagal memproses keputusan.")
            }
        }
    }
}

class MaterialRequestForm(app: MainActivity) : Screen(app, "Ajukan Permintaan Barang") {
    private class ItemDraft(
        val container: LinearLayout,
        var itemField: ChoiceField,
        var uomField: ChoiceField,
        var qtyField: TextField,
    )

    private var refItems: List<JSONObject> = emptyList()
    private val rows = mutableListOf<ItemDraft>()
    private val itemsContainer = app.column()
    private val problem = app.notice("", Tone.DANGER).apply { visibility = View.GONE }

    private var warehouseField: ChoiceField? = null
    private var projectField: ChoiceField? = null
    private val neededDate = DateField(app, "needed_date", "Tanggal Dibutuhkan (opsional)", brief = true)
    private val notesField = TextField(app, "notes", "Keperluan / Catatan Lapangan", lines = 2)

    override val refreshable = false

    override fun load() {
        if (refItems.isNotEmpty()) return
        fetch("/inventory/reference") { data ->
            refItems = data.objects("items")
            val warehouses = data.objects("warehouses")
            val projects = data.objects("projects")

            warehouseField = ChoiceField(
                app,
                "warehouse_id",
                "Gudang Tujuan / Asal",
                listOf("" to "— Pilih Gudang —") + warehouses.map { it.optInt("id").toString() to (it.text("name") ?: "") },
                warehouses.firstOrNull()?.optInt("id")?.toString(),
            )
            projectField = ChoiceField(
                app,
                "project_id",
                "Project (opsional)",
                listOf("" to "— Tanpa Project —") + projects.map { it.optInt("id").toString() to "${it.text("code") ?: ""} · ${it.text("name") ?: ""}" },
                "",
            )

            renderForm()
        }
    }

    private fun renderForm() = redraw {
        content.put(problem, bottom = 10)
        warehouseField?.let { content.put(it, bottom = 12) }
        projectField?.let { content.put(it, bottom = 12) }
        content.put(neededDate, bottom = 12)

        content.put(app.row {
            gravity = Gravity.CENTER_VERTICAL
            fill(app.label("Daftar Material", 15f, Weight.SEMIBOLD))
            put(app.button("+ Tambah Baris", icon = R.drawable.ic_plus) { addItemRow() }, WRAP)
        }, bottom = 8)

        if (rows.isEmpty()) {
            addItemRow()
        }
        content.put(itemsContainer, bottom = 12)
        content.put(notesField, bottom = 16)

        lateinit var submitBtn: ActionButton
        submitBtn = app.button("Kirim Permintaan Barang", ButtonKind.PRIMARY) { submitRequest(submitBtn) }
        content.put(submitBtn)
    }

    private fun addItemRow() {
        if (refItems.isEmpty()) return
        val itemOptions = refItems.map {
            val stock = number(it.optDouble("stock"))
            val uom = it.optJSONObject("base_uom")?.text("code") ?: ""
            it.optInt("id").toString() to "${it.text("code") ?: ""} · ${it.text("name") ?: ""} (Stok: $stock $uom)"
        }
        val firstItem = refItems.first()
        var currentDraft: ItemDraft? = null

        val itemField = ChoiceField(app, "item_id", "Barang", itemOptions, firstItem.optInt("id").toString()) { chosenId ->
            val picked = refItems.firstOrNull { it.optInt("id").toString() == chosenId } ?: return@ChoiceField
            currentDraft?.let { draft -> replaceUomField(draft, picked) }
        }
        val uomField = makeUomField(firstItem)
        val qtyField = TextField(app, "quantity", "Jumlah", type = InputType.TYPE_CLASS_NUMBER or InputType.TYPE_NUMBER_FLAG_DECIMAL).apply {
            beside = 0.45f
            input.hint = "Qty"
        }

        lateinit var rowPanel: LinearLayout
        lateinit var draft: ItemDraft
        rowPanel = app.panel {
            pad(12, 12)
            put(itemField, bottom = 8)
            put(app.row {
                gravity = Gravity.TOP
                put(uomField, 0, weight = 0.55f)
                put(qtyField, 0, weight = 0.45f, start = 10)
            })
        }
        draft = ItemDraft(rowPanel, itemField, uomField, qtyField)
        currentDraft = draft
        rows += draft

        if (rows.size > 1) {
            rowPanel.put(app.button("Hapus baris", ButtonKind.DANGER) {
                rows.remove(draft)
                itemsContainer.removeView(rowPanel)
            }, top = 8)
        }
        itemsContainer.put(rowPanel, bottom = 10)
    }

    private fun replaceUomField(draft: ItemDraft, itemJson: JSONObject) {
        val nextUom = makeUomField(itemJson)
        val parentRow = draft.uomField.parent as? LinearLayout ?: return
        val idx = parentRow.indexOfChild(draft.uomField)
        if (idx >= 0) {
            parentRow.removeViewAt(idx)
            parentRow.addView(nextUom, idx, LinearLayout.LayoutParams(0, LinearLayout.LayoutParams.WRAP_CONTENT, 0.55f))
            draft.uomField = nextUom
        }
    }

    private fun makeUomField(itemJson: JSONObject): ChoiceField {
        val uoms = itemJson.objects("uoms")
        val opts = if (uoms.isNotEmpty()) {
            uoms.map { it.optInt("id").toString() to (it.text("code") ?: "") }
        } else {
            val base = itemJson.optJSONObject("base_uom")
            listOf((base?.optInt("id")?.toString() ?: "") to (base?.text("code") ?: "PCS"))
        }
        return ChoiceField(app, "uom_id", "Satuan", opts, opts.firstOrNull()?.first)
    }

    private fun submitRequest(btn: ActionButton) {
        problem.visibility = View.GONE
        val itemArray = JSONArray()
        for (draft in rows) {
            val qty = draft.qtyField.value?.replace(',', '.')?.toDoubleOrNull()
            val itemId = draft.itemField.value?.toIntOrNull()
            if (itemId == null || qty == null || qty <= 0.0) {
                problem.text = "Pastikan barang dipilih dan jumlah lebih dari 0 pada setiap baris."
                problem.visibility = View.VISIBLE
                scrollTo(problem)
                return
            }
            val line = JSONObject().apply {
                put("item_id", itemId)
                draft.uomField.value?.toIntOrNull()?.let { put("uom_id", it) }
                put("quantity", qty)
            }
            itemArray.put(line)
        }

        val body = mutableMapOf<String, Any?>(
            "items" to itemArray,
            "notes" to notesField.value,
        )
        warehouseField?.value?.toIntOrNull()?.let { body["warehouse_id"] = it }
        projectField?.value?.toIntOrNull()?.let { body["project_id"] = it }
        neededDate.value?.let { body["needed_date"] = it }

        btn.busy("Mengirim…")
        app.background({ app.api.post("/inventory/requests", body) }) { result ->
            btn.busy(null)
            result.onSuccess {
                app.toast(it.text("message") ?: "Permintaan barang dikirim.")
                app.back()
            }.onFailure {
                problem.text = it.message ?: "Gagal mengirim permintaan."
                problem.visibility = View.VISIBLE
                scrollTo(problem)
            }
        }
    }
}
