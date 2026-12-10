package id.tsa.hris

import android.app.AlertDialog
import android.graphics.BitmapFactory
import android.widget.ImageView
import org.json.JSONObject
import java.io.File
import java.time.LocalDate

/** Who is in on one day, the people who need attention first. */
class TeamScreen(app: MainActivity) : Screen(app, if (app.session.profile?.seesEveryone == true) "Semua karyawan" else "Tim saya") {
    private var date = LocalDate.now()
    private var group = 0
    private var answer: JSONObject? = null

    private val groups = listOf(
        "Semua" to emptySet(), "Belum hadir" to setOf("absent", "waiting"), "Terlambat" to setOf("late"),
        "Hadir" to setOf("present"), "Cuti, izin" to setOf("leave", "permit"),
    )

    override fun load() = fetch("/team?date=$date") {
        answer = it
        draw(it)
    }

    private fun draw(data: JSONObject) {
        val people = data.objects("data")
        val inGroup = { index: Int -> people.filter { index == 0 || it.text("status") in groups[index].second } }
        content.put(app.panel {
            put(app.stepper(data.text("title") ?: "", !data.optBoolean("is_today"), { go(-1) }, { go(1) }))
            line()
            put(app.tabs(groups.mapIndexed { index, (name, _) -> "$name ${inGroup(index).size}" }, group) {
                group = it
                answer?.let { known -> redraw { draw(known) } }
            })
            line()
            val shown = inGroup(group)
            if (shown.isEmpty()) {
                put(empty(if (group == 0) "Tidak ada karyawan pada hari itu." else "Tidak ada."))
            }
            shown.forEachIndexed { index, person ->
                if (index > 0) {
                    line()
                }
                put(personItem(person))
            }
        })
    }

    private fun personItem(person: JSONObject) = app.row {
        val late = if (person.text("status") == "late") " ${person.optInt("late_minutes")} mnt" else ""
        fill(app.item(
            person.text("name") ?: "", person.text("note") ?: person.text("job_title"), (person.text("status_label") ?: "") + late, statusColor(person.text("status")),
            person.text("check_in")?.let { "$it – ${person.text("check_out") ?: "…"}" }, app.initials(person.text("initials") ?: ""),
        ))
        person.text("phone")?.takeIf { it.isNotBlank() && person.text("status") in setOf("absent", "waiting") }?.let { number ->
            put(app.iconButton(R.drawable.ic_chat, "Chat WhatsApp ${person.text("name")}", R.color.ok) { app.whatsapp(number, reminder(person)) }, 48, 48)
        }
    }

    /** A ready-made reminder to check in, which the sender can still change in WhatsApp. */
    private fun reminder(person: JSONObject): String {
        val name = person.text("name")?.substringBefore(" ")?.lowercase()?.replaceFirstChar { it.uppercase() } ?: ""
        val day = if (date == java.time.LocalDate.now()) "hari ini" else "tanggal ${date.dayOfMonth}/${date.monthValue}"
        return "Halo $name, $day Anda belum absen masuk di aplikasi ${AppBranding.appName(app)}. Mohon segera absen, atau kabari bila sedang ada kendala. Terima kasih."
    }

    private fun go(days: Long) {
        date = date.plusDays(days)
        restart()
    }
}

/** Requests and attendance corrections waiting for this user's decision. */
class ApprovalsScreen(app: MainActivity) : Screen(app, "Persetujuan") {
    private var group = 0
    private var answer: JSONObject? = null

    override fun load() = fetch("/approvals") {
        answer = it
        draw(it)
    }

    private fun draw(data: JSONObject) {
        val requests = data.objects("data")
        val corrections = data.objects("corrections")
        content.put(app.panel {
            put(app.tabs(listOf("Pengajuan ${requests.size}", "Koreksi absen ${corrections.size}"), group) {
                group = it
                answer?.let { known -> redraw { draw(known) } }
            })
            if ((if (group == 0) requests else corrections).isEmpty()) {
                line()
                put(empty("Tidak ada yang menunggu keputusan Anda."))
            }
        })
        if (group == 0) {
            requests.forEach { request(it) }
        } else {
            corrections.forEach { correction(it) }
        }
    }

    private fun request(item: JSONObject) = card(
        item, "${item.text("label")} ${item.text("detail")}", listOfNotNull("Diajukan ${item.text("submitted_at")}", if (item.optInt("layers") > 1) "lapis ${item.optInt("layer")} dari ${item.optInt("layers")}" else null, item.text("waiting_for")?.let { "menunggu $it" }, item.text("pay")?.replaceFirstChar { it.lowercase() }).joinToString(", "), item.optBoolean("has_attachment"),
        "/approvals/${item.optInt("id")}/action", "comments", item.optBoolean("direct"),
    )

    private fun correction(item: JSONObject) = card(
        item, "${item.text("date")}\nMasuk ${item.text("check_in")}, pulang ${item.text("check_out") ?: "belum"}", null, false,
        "/corrections/${item.optInt("id")}/action", "review_note",
    )

    /** direct: a leader's approval that closes every layer still open. */
    private fun card(item: JSONObject, detail: String, footnote: String?, attachment: Boolean, path: String, noteKey: String, direct: Boolean = false) {
        val name = item.text("employee") ?: "Karyawan"
        lateinit var approve: ActionButton
        lateinit var reject: ActionButton
        content.put(app.panel {
            put(app.item(name, item.text("job_title"), lead = app.initials(item.text("initials") ?: "")))
            line()
            put(app.column {
                pad(14, 11)
                put(app.label(detail, 14f, Weight.SEMIBOLD))
                item.text("reason")?.ifBlank { null }?.let { put(app.label(it), top = 4) }
                footnote?.let { put(app.label(it, 13f, color = R.color.muted), top = 4) }
                if (direct) {
                    put(app.notice("Setujui langsung: keputusan Anda menutup semua lapis yang tersisa.", Tone.WARNING), top = 10)
                }
                if (attachment) {
                    put(app.button("Lihat lampiran", icon = R.drawable.ic_clip) { openAttachment(item) }, top = 12)
                }
                put(app.row {
                    reject = app.button("Tolak", ButtonKind.DANGER) { askReason(name) { note -> decide(path, mapOf("action" to "rejected", noteKey to note), reject, approve) } }
                    val verb = if (direct) "Setujui langsung" else "Setujui"
                    approve = app.button(verb, ButtonKind.PRIMARY) {
                        val note = if (direct) "$detail\n\nPenyetuju lain tidak perlu memutuskan lagi." else detail
                        confirm("$verb untuk $name?", note, verb) { decide(path, mapOf("action" to "approved"), approve, reject) }
                    }
                    fill(reject)
                    fill(approve, start = 10)
                }, top = 14)
            })
        }, top = 10)
    }

    private fun decide(path: String, values: Map<String, String>, pressed: ActionButton, other: ActionButton) {
        pressed.busy("Mengirim…")
        other.available(false)
        app.background({ app.api.post(path, values) }) { result ->
            pressed.busy(null)
            other.available(true)
            app.toast(result.fold({ it.text("message") ?: "Tersimpan." }, { it.message ?: "" }))
            load()
            app.refreshProfile()
        }
    }

    /** A rejection always carries a reason, so the employee knows why. */
    private fun askReason(name: String, send: (String) -> Unit) {
        val field = TextField(app, "note", "Alasan penolakan", "$name akan membaca alasan ini.", 3)
        field.pad(22, 12)
        val dialog = AlertDialog.Builder(app).setTitle("Tolak pengajuan").setView(field).setNegativeButton("Batal", null).setPositiveButton("Tolak", null).create()
        dialog.setOnShowListener {
            dialog.getButton(AlertDialog.BUTTON_POSITIVE).setOnClickListener {
                val note = field.value
                if (note == null) {
                    field.error("Tulis alasannya.")
                } else {
                    dialog.dismiss()
                    send(note)
                }
            }
        }
        dialog.show()
    }

    private fun openAttachment(item: JSONObject) {
        app.toast("Membuka lampiran…")
        val type = item.text("request_type")
        val id = item.optInt("request_id")
        val directory = File(app.cacheDir, "attachments")
        app.background({
            directory.listFiles()?.forEach { it.delete() }
            app.api.download("/requests/$type/$id/attachment", directory, "lampiran-$type-$id")
        }) { result ->
            result.onSuccess { (file, mime) ->
                val image = if (mime.startsWith("image/")) BitmapFactory.decodeFile(file.path) else null
                if (image == null) {
                    app.files.show(file, mime)
                } else {
                    AlertDialog.Builder(app).setView(ImageView(app).apply {
                        setImageBitmap(image)
                        adjustViewBounds = true
                        contentDescription = "Lampiran ${item.text("employee")}"
                    }).setPositiveButton("Tutup", null).show()
                }
            }.onFailure { app.toast(it.message ?: "") }
        }
    }
}
