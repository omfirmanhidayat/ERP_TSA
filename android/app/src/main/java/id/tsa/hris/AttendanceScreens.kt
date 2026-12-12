package id.tsa.hris

import android.Manifest
import android.content.Intent
import android.location.Location
import android.net.Uri
import android.os.Bundle
import android.provider.Settings
import android.widget.TextView
import org.json.JSONObject
import java.time.LocalDate
import java.time.LocalTime
import java.time.YearMonth

/**
 * Today's attendance, the figures for this role, and the way to everything else. Laid out like the attendance
 * design the team chose, in the language of DESIGN-apple.md: a black tile behind the month's figures, a white card
 * with check-in and check-out, the menu as icon tiles, and a slide-to-confirm control above the tab bar.
 */
class HomeScreen(app: MainActivity) : Screen(app, "Beranda") {
    private val position = Position(app) { showPosition() }
    private var sites: List<JSONObject> = emptyList()
    private var action: String? = null
    private var closedMessage: String? = null
    private var sending = false
    private var shiftEnds: LocalTime? = null
    private var asked = false
    private var fresh = true
    private var next: (() -> Unit)? = null
    private val band = Band(app.getColor(R.color.chrome))

    private val place = app.label("", 14f, color = R.color.ink).apply { maxLines = 2 }
    private val button = SwipeAction(app, "Absen masuk") { next?.invoke() }
    private val dock = app.column {
        setBackgroundColor(app.getColor(R.color.surface))
        visibility = android.view.View.GONE
        put(android.view.View(app).apply { setBackgroundColor(app.getColor(R.color.line_2)) }, height = 1)
        put(app.column {
            setPadding(app.dp(16), app.dp(10), app.dp(16), app.dp(12))
            put(app.row {
                gravity = android.view.Gravity.CENTER
                put(app.icon(R.drawable.ic_pin, R.color.muted), 16, 16)
                put(place, WRAP, start = 6)
            })
            put(button, top = 10)
        })
    }

    override val view: android.view.View = app.column {
        put(scrollView, height = 0, weight = 1f)
        put(dock)
    }

    init {
        app.files.orphan = { sendPhoto(it) }
        content.background = band
    }

    override fun onShow() {
        if (app.session.profile?.hasEmployee == true) {
            position.start()
        }
        load()
    }

    override fun onHide() = position.stop()

    override fun load() = fetch("/home") { draw(it) }

    override fun onPermission() {
        position.start()
        if (!position.allowed && asked && !app.shouldShowRequestPermissionRationale(Manifest.permission.ACCESS_FINE_LOCATION)) {
            confirm("Izin lokasi belum diberikan", "Absen hanya bisa dengan lokasi akurat. Buka pengaturan aplikasi, pilih Izin, lalu izinkan lokasi akurat.", "Buka pengaturan") {
                app.startActivity(Intent(Settings.ACTION_APPLICATION_DETAILS_SETTINGS, Uri.fromParts("package", app.packageName, null)))
            }
        }
        showPosition()
    }

    private fun draw(home: JSONObject) {
        val profile = app.session.profile ?: return
        val today = home.optJSONObject("attendance")
        val mine = home.optJSONObject("mine")
        var anchor: android.view.View? = null
        var underTop = false
        if (mine != null) {
            anchor = figures(mine)
        } else if (today == null) {
            content.put(app.label(home.text("title") ?: "", 14f, color = R.color.chrome_muted), top = 4, bottom = 6)
        }
        action = null
        today?.let {
            anchor = clock(it, home.text("title") ?: "", top = if (mine == null) 4 else 14)
            underTop = true
        }
        dock.visibility = if (action == null) android.view.View.GONE else android.view.View.VISIBLE
        anchor?.let { view ->
            view.addOnLayoutChangeListener { v, _, top, _, bottom, _, _, _, _ ->
                band.reach = if (underTop) top + app.dp(44) else bottom + app.dp(18)
                v.post { content.invalidate() }
            }
        } ?: run { band.reach = 0 }
        if (profile.waiting > 0) {
            content.put(app.panel {
                put(app.item("${profile.waiting} pengajuan menunggu keputusan Anda", lead = app.icon(R.drawable.ic_inbox, R.color.status_late)) {
                    app.visit(Tab.APPROVALS) { ApprovalsScreen(app) }
                })
            }, top = 12)
        }
        if (mine != null) {
            menu(profile)
        }
        home.optJSONObject("team")?.let { team(it, profile) }
        mine?.let {
            balance(it)
            week(it)
        }
        if (fresh) {
            fresh = false
            content.rise()
        }
    }

    /** Late and on-time days this month, on the dark tile, as in the design. */
    private fun figures(mine: JSONObject): android.view.View {
        val late = mine.optInt("late")
        val onTime = (mine.optInt("present") - late).coerceAtLeast(0)
        val month = mine.text("month") ?: ""
        val tiles = app.row {
            isBaselineAligned = false
            listOf(Triple(late, "Hari terlambat", R.color.amber_ink), Triple(onTime, "Hari tepat waktu", R.color.chrome_ink)).forEachIndexed { index, (count, name, color) ->
                fill(app.column {
                    gravity = android.view.Gravity.CENTER
                    background = app.shape(R.color.chrome_tile, R.color.chrome_line, CARD)
                    pad(12, 14)
                    put(app.label(count.toString(), 28f, Weight.SEMIBOLD, color).apply { gravity = android.view.Gravity.CENTER }, WRAP)
                    put(app.label(name, 14f, color = R.color.chrome_ink).apply {
                        gravity = android.view.Gravity.CENTER
                        maxLines = 1
                    }, WRAP, top = 2)
                    put(app.label(month, 12f, color = R.color.chrome_muted).apply { gravity = android.view.Gravity.CENTER }, WRAP, top = 1)
                    contentDescription = "$count ${name.lowercase()} bulan $month"
                    pressScale()
                    onTap { app.visit(Tab.ATTENDANCE) { AttendanceScreen(app) } }
                }, start = if (index == 0) 0 else 12)
            }
        }
        content.put(tiles, top = 4)
        return tiles
    }

    /** Today's card: the date and a running clock, check-in and check-out side by side, and the hours worked. */
    private fun clock(today: JSONObject, date: String, top: Int): android.view.View {
        val day = today.getJSONObject("data")
        val checkIn = day.text("check_in")
        val checkOut = day.text("check_out")
        val shift = today.optJSONObject("shift")
        shiftEnds = shift?.text("ends")?.let { LocalTime.parse(it) }
        sites = today.objects("work_sites")
        action = if (checkIn == null) "check-in" else if (checkOut == null) "check-out" else null
        val window = today.optJSONObject("check_in")
        closedMessage = if (action == "check-in" && window != null && !window.optBoolean("open", true)) window.text("message") else null
        if (action == "check-out") {
            sites = sites.filter { it.text("name") == day.text("site") }.ifEmpty { sites }
        }
        val now = app.label("", 15f, Weight.SEMIBOLD).apply { importantForAccessibility = android.view.View.IMPORTANT_FOR_ACCESSIBILITY_NO }
        val worked = app.label("--:--:--", 17f, Weight.SEMIBOLD, if (checkIn == null) R.color.status_idle else R.color.ink)
        val card = app.panel {
            put(app.row {
                pad(16, 14)
                fill(app.column {
                    put(app.label(date, 14f, Weight.SEMIBOLD))
                    shift?.let { put(app.label("Jam kerja ${it.text("starts")}–${it.text("ends")}", 13f, color = R.color.muted), top = 1) }
                })
                put(now, WRAP, start = 12)
            })
            put(app.row {
                gravity = android.view.Gravity.TOP
                isBaselineAligned = false
                setPadding(0, 0, 0, app.dp(4))
                listOf(Triple("Absen masuk", checkIn, R.drawable.ic_enter), Triple("Absen pulang", checkOut, R.drawable.ic_exit)).forEachIndexed { index, (name, time, glyph) ->
                    if (index > 0) {
                        put(android.view.View(app).apply { setBackgroundColor(app.getColor(R.color.line_2)) }, 1, FULL)
                    }
                    fill(app.column {
                        gravity = android.view.Gravity.CENTER_HORIZONTAL
                        pad(10, 6)
                        put(app.row {
                            gravity = android.view.Gravity.CENTER
                            put(android.widget.FrameLayout(app).apply {
                                background = app.shape(R.color.fiber_soft, radius = 8)
                                addView(app.icon(glyph, R.color.fiber), android.widget.FrameLayout.LayoutParams(app.dp(18), app.dp(18), android.view.Gravity.CENTER))
                            }, 32, 32)
                            put(app.label(name, 15f, Weight.SEMIBOLD), WRAP, start = 10)
                        }, WRAP)
                        put(app.label(time ?: "--:--", 28f, Weight.SEMIBOLD, if (time == null) R.color.status_idle else R.color.ink).apply { gravity = android.view.Gravity.CENTER }, WRAP, top = 10)
                        put(app.row {
                            gravity = android.view.Gravity.CENTER
                            put(app.icon(R.drawable.ic_pin, R.color.muted), 14, 14)
                            put(app.label(if (time == null) "Lokasi" else day.text("site") ?: "Lokasi", 13f, color = R.color.muted).apply { maxLines = 1 }, WRAP, start = 4)
                        }, WRAP, top = 6)
                    })
                }
            })
            put(app.column {
                setPadding(app.dp(14), app.dp(8), app.dp(14), app.dp(14))
                put(app.row {
                background = app.shape(R.color.mist, radius = 11)
                pad(12, 10)
                put(android.widget.FrameLayout(app).apply {
                    background = app.shape(R.color.surface, R.color.line_2, 8)
                    addView(app.icon(R.drawable.ic_clock, R.color.fiber), android.widget.FrameLayout.LayoutParams(app.dp(18), app.dp(18), android.view.Gravity.CENTER))
                }, 32, 32)
                fill(app.label("Jam kerja hari ini", 15f, Weight.SEMIBOLD), start = 10)
                put(worked, WRAP, start = 8)
                })
            })
            remark(day)?.let { (text, color) -> put(app.label(text, 14f, Weight.SEMIBOLD, color).apply { setPadding(app.dp(16), 0, app.dp(16), app.dp(14)) }) }
        }
        content.put(card, top = top)
        tick(now, worked, checkIn, checkOut)
        showPosition()
        return card
    }

    /** The clock on the card and the hours worked, every second while the card is on screen. */
    private fun tick(now: TextView, worked: TextView, checkIn: String?, checkOut: String?) {
        val step = object : Runnable {
            override fun run() {
                val time = LocalTime.now()
                now.text = String.format("%02d:%02d:%02d", time.hour, time.minute, time.second)
                if (checkIn != null) {
                    val from = LocalTime.parse(checkIn)
                    val until = checkOut?.let { LocalTime.parse(it) } ?: time
                    val seconds = java.time.Duration.between(from, until).seconds.coerceAtLeast(0)
                    worked.text = String.format("%02d:%02d:%02d", seconds / 3600, seconds % 3600 / 60, seconds % 60)
                    worked.contentDescription = "${seconds / 3600} jam ${seconds % 3600 / 60} menit"
                }
                if (now.isAttachedToWindow || !now.isLaidOut) {
                    now.postDelayed(this, 1000)
                }
            }
        }
        step.run()
    }

    /** Requests and the employee's own pages as icon tiles. */
    private fun menu(profile: Profile) {
        val tiles = RequestType.entries.filter { it != RequestType.ASSET || profile.requestsOwnAssets }
            .map { type -> MenuTile(type.label, type.icon, "Ajukan ${type.label}") { app.show(app.requestForm(type)) } } +
            listOfNotNull(
                MenuTile("Kehadiran", R.drawable.ic_calendar, "Kehadiran saya") { app.visit(Tab.ATTENDANCE) { AttendanceScreen(app) } },
                MenuTile("Slip gaji", R.drawable.ic_receipt) { app.visit(Tab.PAYSLIPS) { PayslipsScreen(app) } },
                MenuTile("Scanner Barcode", R.drawable.ic_camera, badge = profile.pendingScanApprovals) { app.visit(Tab.SCANNER) { BarcodeScannerScreen(app) } }.takeIf { (profile.canScanBarcode || profile.canApproveScan) && Tab.SCANNER !in profile.tabs },
                MenuTile("Aset saya", R.drawable.ic_tag) { app.show(MyAssetsScreen(app)) }.takeIf { profile.seesOwnAssets && Tab.ASSETS !in profile.tabs },
            )
        content.put(app.panel {
            head("Menu")
            put(app.menuGrid(tiles))
        }, top = 12)
    }

    /** Who is in today and over the last working days, for supervisors and HR. */
    private fun team(team: JSONObject, profile: Profile) {
        val scheduled = team.optInt("scheduled")
        val attended = team.optInt("present") + team.optInt("late")
        val groups = listOf(
            Triple("Tepat waktu", team.optInt("present"), R.color.status_present), Triple("Terlambat", team.optInt("late"), R.color.status_late),
            Triple("Cuti, izin", team.optInt("away"), R.color.status_excused), Triple("Belum absen", team.optInt("waiting"), R.color.status_idle),
            Triple("Tanpa keterangan", team.optInt("absent"), R.color.status_absent),
        )
        content.put(app.panel {
            head(if (profile.seesEveryone) "Karyawan hari ini" else "Tim hari ini", "$attended dari $scheduled masuk")
            if (scheduled == 0) {
                put(empty("Tidak ada yang dijadwalkan bekerja hari ini."))
            } else {
                put(app.row {
                    pad(14, 12)
                    put(Ring(app, groups.map { it.second to it.third }, Math.round(attended * 100f / scheduled), fresh), 104, 104)
                    fill(app.column {
                        groups.forEach { (name, count, color) ->
                            put(app.row {
                                put(android.view.View(app).apply { background = app.shape(color, radius = 4) }, 8, 8)
                                fill(app.label(name, 13f), start = 8)
                                put(app.label(count.toString(), 13f, Weight.BOLD), WRAP)
                            }, top = 3)
                        }
                    }, start = 18)
                    onTap { app.visit(Tab.TEAM) { TeamScreen(app) } }
                })
            }
            val trend = team.objects("trend")
            if (trend.size > 1) {
                line()
                put(app.column {
                    pad(14, 10)
                    put(app.label("${trend.size} hari kerja terakhir", 12.5f, color = R.color.muted))
                    val bars = trend.map { day ->
                        Bar(day.text("label") ?: "", listOf("present" to R.color.status_present, "late" to R.color.status_late, "excused" to R.color.status_excused, "absent" to R.color.status_absent)
                            .map { (key, color) -> day.optInt(key).toFloat() to color }, "${day.optInt("present") + day.optInt("late")}")
                    }
                    put(BarChart(app, bars, bars.maxOf { bar -> bar.parts.sumOf { it.first.toDouble() } }.toFloat().coerceAtLeast(1f), fresh).apply {
                        contentDescription = "Yang masuk: " + bars.joinToString { "${it.label} ${it.value} orang" }
                    }, top = 2)
                })
            }
        }, top = 10)
    }

    /** What is left of the year's leave and the days away this month. */
    private fun balance(mine: JSONObject) {
        val leave = mine.optJSONObject("leave")
        val month = mine.text("month") ?: ""
        content.put(app.stats(listOf(
            Stat("Sisa cuti", R.drawable.ic_calendar, leave?.optDouble("left")?.coerceAtLeast(0.0) ?: 0.0, "hari", leave?.let { "dari ${it.optInt("quota")} setahun" } ?: "Belum ada jatah") { app.visit(Tab.REQUESTS) { RequestsScreen(app) } },
            Stat("Cuti, izin", R.drawable.ic_door, mine.optInt("away").toDouble(), "hari", if (mine.optInt("absent") > 0) "${mine.optInt("absent")} tanpa keterangan" else month) { app.visit(Tab.REQUESTS) { RequestsScreen(app) } },
        ), fresh), top = 12)
    }

    private fun week(mine: JSONObject) {
        val days = mine.objects("week")
        if (days.none { it.optDouble("hours") > 0 }) {
            return
        }
        val bars = days.map { day ->
            val hours = day.optDouble("hours").toFloat()
            Bar(day.text("label") ?: "", listOf(hours to if (day.text("status") == "late") R.color.status_late else R.color.status_present), if (hours > 0) number(hours.toDouble()) else null)
        }
        content.put(app.panel {
            head("Jam kerja tujuh hari terakhir", "${number(mine.optDouble("worked_hours"))} jam bulan ini")
            put(app.column {
                pad(14, 8)
                put(BarChart(app, bars, bars.maxOf { it.parts[0].first }.coerceAtLeast(8f), fresh).apply {
                    contentDescription = bars.joinToString { "${it.label} ${it.value ?: "0"} jam" }
                })
            })
        }, top = 10)
    }

    /** What is worth saying about today, with its colour. */
    private fun remark(day: JSONObject): Pair<String, Int>? {
        val note = day.text("note")?.let { ": $it" } ?: ""
        return when (day.text("status")) {
            "late" -> "Terlambat ${day.optInt("late_minutes")} menit" to R.color.amber_ink
            "leave", "permit" -> "${day.text("status_label")}$note" to R.color.fiber_dark
            "off", "holiday" -> "${day.text("status_label")}$note. Anda tetap bisa absen jika masuk kerja." to R.color.muted
            "absent" -> "Jam kerja sudah lewat dan Anda belum absen." to R.color.danger
            else -> if (day.text("check_out") != null) "Absen hari ini sudah lengkap." to R.color.ok else null
        }
    }

    private fun buttonText(): String = if (action == "check-out") "Absen pulang" else "Absen masuk"

    /** Say where the phone is and what the button does next. */
    private fun showPosition() {
        val text = place
        val control = button
        if (sending || action == null) {
            return
        }
        closedMessage?.let {
            text.text = it
            control.visibility = android.view.View.GONE
            next = null
            return
        }
        control.visibility = android.view.View.VISIBLE
        val here = position.current
        val nearest = here?.let { spot -> sites.map { it to spot.distanceTo(it) }.minByOrNull { it.second } }
        val radius = nearest?.first?.optInt("radius") ?: 0
        when {
            sites.isEmpty() -> say(text, control, "Lokasi kerja Anda belum ditetapkan. Hubungi HR.", buttonText(), null)
            !position.allowed -> say(text, control, "Aplikasi perlu lokasi Anda untuk mencatat absen.", "Izinkan lokasi") {
                asked = true
                app.requestPermissions(arrayOf(Manifest.permission.ACCESS_FINE_LOCATION, Manifest.permission.ACCESS_COARSE_LOCATION), 1)
            }
            !position.switchedOn -> say(text, control, "Lokasi di ponsel ini sedang mati.", "Nyalakan lokasi") { app.startActivity(Intent(Settings.ACTION_LOCATION_SOURCE_SETTINGS)) }
            nearest == null -> say(text, control, "Mencari lokasi Anda. Di dalam gedung bisa perlu waktu lebih lama.", buttonText(), null)
            nearest.second > radius -> say(text, control, "${distance(nearest.second)} dari ${nearest.first.text("name")}. Mendekat sampai $radius m untuk absen.", buttonText(), null)
            else -> say(text, control, "Anda di area ${nearest.first.text("name")}, ${distance(nearest.second)} dari titik absen.", buttonText()) { punch(nearest.first, here) }
        }
    }

    private fun say(text: TextView, control: SwipeAction, message: String, label: String, action: (() -> Unit)?) {
        text.text = message
        control.swipe = label == buttonText()
        control.rename(label)
        control.available(action != null)
        next = action
    }

    private fun Location.distanceTo(site: JSONObject): Float {
        val result = FloatArray(1)
        Location.distanceBetween(latitude, longitude, site.getDouble("latitude"), site.getDouble("longitude"), result)
        return result[0]
    }

    /** Checking out can be done only once a day, so a tap during working hours is asked about first. */
    private fun punch(site: JSONObject, here: Location) {
        val ends = shiftEnds
        if (action == "check-out" && ends != null && LocalTime.now() < ends) {
            confirm("Absen pulang sekarang?", "Jam kerja Anda sampai $ends. Absen pulang hanya bisa sekali sehari.", "Absen pulang") { takePhoto(site, here) }
        } else {
            takePhoto(site, here)
        }
    }

    private fun takePhoto(site: JSONObject, here: Location) {
        app.punch = Bundle().apply {
            putString("action", action)
            putInt("site", site.getInt("id"))
            putDouble("latitude", here.latitude)
            putDouble("longitude", here.longitude)
            putInt("accuracy", here.accuracy.toInt().coerceIn(0, 1000))
        }
        app.files.photograph(selfie = true) { sendPhoto(it) }
    }

    private fun sendPhoto(photo: Result<Upload>) {
        val punch = app.punch ?: return
        app.punch = null
        val upload = photo.getOrElse {
            app.toast(it.message ?: "")
            return
        }
        sending = true
        button.busy("Mengirim absen…")
        val values = mapOf(
            "work_site_id" to punch.getInt("site"), "latitude" to punch.getDouble("latitude"), "longitude" to punch.getDouble("longitude"),
            "accuracy_meters" to punch.getInt("accuracy"),
        )
        app.background({ app.api.post("/attendance/${punch.getString("action")}", values, upload) }) { result ->
            sending = false
            button.busy(null)
            app.toast(result.fold({ it.text("message") ?: "Absen tercatat." }, { it.message ?: "" }))
            load()
        }
    }
}


/** One month of the employee's own days. */
class AttendanceScreen(app: MainActivity) : Screen(app, "Kehadiran saya") {
    private var month = LocalDate.now().let {
        if (it.dayOfMonth >= 21) YearMonth.from(it).plusMonths(1) else YearMonth.from(it)
    }

    override fun load() = fetch("/attendance?month=$month") { draw(it) }

    private fun draw(data: JSONObject) {
        CorrectionForm.remember(data)
        val totals = data.getJSONObject("totals")
        content.put(app.panel {
            put(app.stepper(data.text("title") ?: "", !data.optBoolean("is_current"), { go(-1) }, { go(1) }))
            line()
            put(app.figures(listOf(
                Triple(totals.optInt("present").toString(), "Hadir", R.color.fiber),
                Triple(totals.optInt("late").toString(), "Terlambat", R.color.amber_ink),
                Triple(totals.optInt("away").toString(), "Cuti, izin", R.color.ink),
                Triple(totals.optInt("absent").toString(), "Tanpa ket.", if (totals.optInt("absent") > 0) R.color.danger else R.color.ink),
            )))
        })
        val days = data.objects("data")
        content.put(app.panel {
            put(app.item("Koreksi absen", "Lihat koreksi yang pernah diajukan", lead = app.icon(R.drawable.ic_edit, R.color.muted)) { app.show(CorrectionsScreen(app)) })
        }, top = 12)
        content.put(app.panel {
            if (days.isEmpty()) {
                put(empty("Belum ada catatan pada periode ini."))
            }
            days.forEachIndexed { index, day ->
                if (index > 0) {
                    line()
                }
                put(dayItem(day))
            }
        }, top = 12)
        if (days.any { it.optBoolean("can_correct") }) {
            content.put(app.label("Ketuk sebuah hari untuk mengajukan koreksi jam.", 13f, color = R.color.muted), top = 10)
        }
    }

    private fun dayItem(day: JSONObject) = app.item(
        day.text("label") ?: "",
        when {
            day.optBoolean("correction_pending") -> "Koreksi menunggu persetujuan"
            day.optBoolean("missing_check_out") -> "Belum absen pulang"
            else -> day.text("note") ?: day.text("site")
        },
        (day.text("status_label") ?: "") + if (day.text("status") == "late") " ${day.optInt("late_minutes")} mnt" else "", statusColor(day.text("status")),
        day.text("check_in")?.let { "$it – ${day.text("check_out") ?: "…"}" },
        action = if (day.optBoolean("can_correct")) {
            { app.show(CorrectionForm(app, LocalDate.parse(day.getString("date")), day.text("check_in"), day.text("check_out"))) }
        } else {
            null
        },
    )

    private fun go(months: Long) {
        month = month.plusMonths(months)
        restart()
    }
}

class CorrectionsScreen(app: MainActivity) : Screen(app, "Koreksi absen") {
    override fun load() = fetch("/corrections") { data ->
        CorrectionForm.remember(data)
        content.put(app.button("Ajukan koreksi", ButtonKind.PRIMARY, R.drawable.ic_plus) { app.show(CorrectionForm(app, LocalDate.now().minusDays(1).coerceAtLeast(CorrectionForm.earliest), null, null)) })
        CorrectionForm.rule?.let { content.put(app.label(it, 13f, color = R.color.muted), top = 8) }
        content.put(app.panel {
            val rows = data.objects("data")
            if (rows.isEmpty()) {
                put(empty("Anda belum pernah mengajukan koreksi."))
            }
            rows.forEachIndexed { index, row ->
                if (index > 0) {
                    line()
                }
                val (status, color) = requestStatus(row.text("status"))
                val note = row.text("note")?.let { "\n${row.text("reviewer") ?: "Penyetuju"}: $it" } ?: ""
                put(app.item(row.text("date") ?: "", (row.text("reason") ?: "") + note, status, color, "${row.text("check_in")} – ${row.text("check_out") ?: "…"}"))
            }
        }, top = 16)
    }
}

class CorrectionForm(app: MainActivity, date: LocalDate, checkIn: String?, checkOut: String?) : FormScreen(app, "Koreksi absen", "Kirim koreksi") {
    private val day = DateField(app, "work_date", "Tanggal", date, earliest, LocalDate.now())
    private val starts = TimeField(app, "check_in_time", "Jam masuk sebenarnya", checkIn)
    private val ends = TimeField(app, "check_out_time", "Jam pulang sebenarnya", checkOut, 16)
    private val reason = TextField(app, "reason", "Alasan", "Contoh: ponsel mati saat pulang.", 3)

    override fun build() {
        fields += listOf(day, starts, ends, reason)
        ready(app.label(listOfNotNull(rule, "Atasan atau HR memeriksa koreksi sebelum jamnya berubah.").joinToString(" "), color = R.color.muted))
    }

    override fun missing(): Pair<Field, String>? = when {
        starts.value == null -> starts to "Pilih jam masuk."
        ends.value == null && day.date != LocalDate.now() -> ends to "Pilih jam pulang."
        reason.value == null -> reason to "Tulis alasannya."
        else -> null
    }

    override fun submit(): String = app.api.post("/corrections", fields.associate { it.key to it.value }).text("message") ?: "Koreksi dikirim."

    companion object {
        /** First date HR still allows a correction for (H+n set on the web), as the server last said. */
        var earliest: LocalDate = LocalDate.now().minusDays(31)
            private set
        var rule: String? = null
            private set

        fun remember(data: JSONObject) {
            data.text("correctable_from")?.let { runCatching { earliest = LocalDate.parse(it) } }
            data.text("correction_rule")?.let { rule = it }
        }
    }
}
