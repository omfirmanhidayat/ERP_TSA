package id.tsa.hris

import android.Manifest
import android.content.Intent
import android.content.res.ColorStateList
import android.location.Location
import android.net.Uri
import android.os.Bundle
import android.provider.Settings
import android.text.TextUtils
import android.view.Gravity
import android.view.View
import android.widget.FrameLayout
import android.widget.ImageView
import android.widget.LinearLayout
import android.widget.TextView
import org.json.JSONObject
import java.time.LocalDate
import java.time.LocalTime
import java.time.YearMonth

/**
 * Glass Beranda: greeting & live clock strip, the attendance hero card with today's times, fluid monthly metrics,
 * quick shortcuts, team ring, and 7-day hours chart. The slide-to-punch control with its GPS status floats in a glass
 * card just above the navbar, so it stays in reach of the thumb wherever the page is scrolled.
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

    private val statusIcon = app.icon(R.drawable.ic_pin, R.color.muted)
    private val place = app.label("", 13.5f, color = R.color.ink)
    private val statusGo = app.icon(R.drawable.ic_right, R.color.muted).apply { visibility = View.GONE }
    private val statusBanner = app.row {
        gravity = Gravity.CENTER_VERTICAL
        pad(12, 8)
        background = app.shape(R.color.glass_inner, R.color.glass_edge, 14)
        put(statusIcon, 18, 18)
        fill(place, start = 10)
        put(statusGo, 18, 18, start = 8)
    }
    private val button = SwipeAction(app, "Absen masuk") { next?.invoke() }

    /** Where the phone is and the slider, kept across reloads so a redraw never cuts off a slide. */
    private val punchPanel = app.column {
        background = app.glass(24, R.color.glass_bar)
        // Taps on the panel stop here instead of reaching the page underneath.
        isClickable = true
        elevation = app.dp(6).toFloat()
        pad(10, 10)
        put(statusBanner)
        put(button, top = 8)
        visibility = View.GONE
    }

    override val floating: View
        get() = punchPanel

    init {
        app.files.orphan = { sendPhoto(it) }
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
        val dateTitle = home.text("title") ?: ""
        val shift = today?.optJSONObject("shift")

        action = null
        today?.let { prepare(it) }
        punchPanel.visibility = if (action != null) View.VISIBLE else View.GONE
        val liveClock = heroHeader(dateTitle, shift, top = 2)
        if (today != null) {
            clock(today, liveClock)
        } else {
            tick(liveClock)
        }

        if (profile.waiting > 0) {
            content.put(app.row {
                background = app.shape(R.color.amber_soft, R.color.glass_edge, CARD)
                pad(16, 13)
                put(FrameLayout(app).apply {
                    background = app.shape(R.color.surface, radius = 12)
                    addView(app.icon(R.drawable.ic_inbox, R.color.amber_ink), FrameLayout.LayoutParams(app.dp(20), app.dp(20), Gravity.CENTER))
                }, 38, 38)
                fill(app.column {
                    put(app.label("${profile.waiting} pengajuan menunggu keputusan", 14.5f, Weight.SEMIBOLD, R.color.ink))
                    put(app.label("Ketuk untuk meninjau persetujuan", 12.5f, color = R.color.amber_ink), top = 2)
                }, start = 12)
                put(app.icon(R.drawable.ic_right, R.color.amber_ink), 16, 16, start = 8)
                pressScale()
                onTap { app.visit(Tab.APPROVALS) { ApprovalsScreen(app) } }
            }, top = 12)
        }

        mine?.let { monthlySummary(it) }
        if (mine != null) {
            menu(profile)
        }
        home.optJSONObject("team")?.let { team(it, profile) }
        mine?.let { week(it) }

        if (fresh) {
            fresh = false
            content.rise()
        }
    }

    /** Dynamic greeting, readable date headline, optional shift pill, and live ticking clock pill. */
    private fun heroHeader(dateTitle: String, shift: JSONObject?, top: Int): TextView {
        val hour = LocalTime.now().hour
        val greeting = when (hour) {
            in 4..10 -> "Selamat pagi"
            in 11..14 -> "Selamat siang"
            in 15..17 -> "Selamat sore"
            else -> "Selamat malam"
        }
        val clockPill = app.label("", 13.5f, Weight.SEMIBOLD, R.color.fiber_dark).apply {
            background = app.shape(R.color.fiber_soft, R.color.glass_edge, PILL)
            pad(12, 6)
            importantForAccessibility = View.IMPORTANT_FOR_ACCESSIBILITY_NO
        }
        content.put(app.row {
            gravity = Gravity.CENTER_VERTICAL
            setPadding(app.dp(2), app.dp(2), app.dp(2), app.dp(4))
            fill(app.column {
                put(app.label(greeting, 13f, Weight.MEDIUM, R.color.muted))
                if (dateTitle.isNotBlank()) {
                    put(app.label(dateTitle, 18.5f, Weight.SEMIBOLD, R.color.ink).apply {
                        maxLines = 1
                        ellipsize = TextUtils.TruncateAt.END
                    }, top = 1)
                }
                shift?.let {
                    put(app.label("Shift ${it.text("starts")}–${it.text("ends")}", 12f, Weight.MEDIUM, R.color.fiber_dark).apply {
                        background = app.shape(R.color.pill, radius = PILL)
                        pad(9, 3)
                    }, WRAP, top = 6)
                }
            })
            put(clockPill, WRAP, start = 12)
        }, top = top)
        return clockPill
    }

    /** Monthly KPI strip: On-time, Late, and Leave balance in 3 equal glass tiles, plus secondary summary pills. */
    private fun monthlySummary(mine: JSONObject) {
        val late = mine.optInt("late")
        val onTime = (mine.optInt("present") - late).coerceAtLeast(0)
        val month = mine.text("month") ?: ""
        val leave = mine.optJSONObject("leave")
        val leaveLeft = leave?.optDouble("left")?.coerceAtLeast(0.0) ?: 0.0
        val quota = leave?.optInt("quota") ?: 0
        val away = mine.optInt("away")
        val absent = mine.optInt("absent")

        content.put(app.row {
            setPadding(app.dp(2), app.dp(2), app.dp(2), app.dp(2))
            fill(app.label("Ringkasan bulan ini", 15f, Weight.SEMIBOLD, R.color.ink))
            put(app.row {
                gravity = Gravity.CENTER_VERTICAL
                put(app.label(month, 12.5f, Weight.MEDIUM, R.color.fiber_dark))
                put(app.icon(R.drawable.ic_right, R.color.fiber_dark), 14, 14, start = 4)
                onTap { app.visit(Tab.ATTENDANCE) { AttendanceScreen(app) } }
            }, WRAP)
        }, top = 16)

        val metrics = listOf(
            Triple(onTime.toString(), "Tepat waktu", R.color.ok) to { app.visit(Tab.ATTENDANCE) { AttendanceScreen(app) } },
            Triple(late.toString(), "Terlambat", R.color.amber_ink) to { app.visit(Tab.ATTENDANCE) { AttendanceScreen(app) } },
            Triple(number(leaveLeft), if (quota > 0) "Sisa cuti/$quota" else "Sisa cuti", R.color.fiber_dark) to { app.visit(Tab.REQUESTS) { RequestsScreen(app) } },
        )
        content.put(app.row {
            isBaselineAligned = false
            metrics.forEachIndexed { index, (triple, actionTap) ->
                val (figure, labelText, color) = triple
                fill(app.column {
                    background = app.shape(R.color.glass, R.color.glass_edge, CARD)
                    pad(12, 12)
                    put(app.label(figure, 23f, Weight.SEMIBOLD, color))
                    put(app.label(labelText, 12f, Weight.MEDIUM, R.color.muted).apply {
                        maxLines = 1
                        ellipsize = TextUtils.TruncateAt.END
                    }, top = 2)
                    contentDescription = "$figure $labelText"
                    pressScale()
                    onTap(actionTap)
                }, start = if (index == 0) 0 else 10)
            }
        }, top = 8)

        if (away > 0 || absent > 0) {
            content.put(app.row {
                if (away > 0) {
                    fill(app.row {
                        background = app.glass(12)
                        pad(12, 9)
                        put(app.icon(R.drawable.ic_door, R.color.fiber_dark), 15, 15)
                        fill(app.label("Cuti / Izin", 12.5f, color = R.color.muted), start = 7)
                        put(app.label("$away hr", 13f, Weight.SEMIBOLD, R.color.ink), WRAP, start = 6)
                        onTap { app.visit(Tab.REQUESTS) { RequestsScreen(app) } }
                    })
                }
                if (absent > 0) {
                    fill(app.row {
                        background = app.shape(R.color.danger_soft, R.color.glass_edge, 12)
                        pad(12, 9)
                        put(app.icon(R.drawable.ic_warn, R.color.danger), 15, 15)
                        fill(app.label("Tanpa keterangan", 12.5f, color = R.color.danger), start = 7)
                        put(app.label("$absent hr", 13f, Weight.SEMIBOLD, R.color.danger), WRAP, start = 6)
                        onTap { app.visit(Tab.ATTENDANCE) { AttendanceScreen(app) } }
                    }, start = if (away > 0) 10 else 0)
                }
            }, top = 8)
        }
    }

    /** What the slider does next today, where it may be done, and whether check-in is closed. */
    private fun prepare(today: JSONObject) {
        val day = today.getJSONObject("data")
        val checkIn = day.text("check_in")
        val checkOut = day.text("check_out")
        shiftEnds = today.optJSONObject("shift")?.text("ends")?.let { LocalTime.parse(it) }
        sites = today.objects("work_sites")
        action = if (checkIn == null) "check-in" else if (checkOut == null) "check-out" else null
        val window = today.optJSONObject("check_in")
        closedMessage = if (action == "check-in" && window != null && !window.optBoolean("open", true)) window.text("message") else null
        if (action == "check-out") {
            sites = sites.filter { it.text("name") == day.text("site") }.ifEmpty { sites }
        }
    }

    /** Attendance hero card in glass: status pill + duration, and the Masuk & Pulang times side by side. */
    private fun clock(today: JSONObject, now: TextView) {
        val day = today.getJSONObject("data")
        val checkIn = day.text("check_in")
        val checkOut = day.text("check_out")

        val worked = app.label("--:--:--", 14.5f, Weight.SEMIBOLD, if (checkIn == null) R.color.status_idle else R.color.ink)
        val (statusTitle, statusTone) = heroStatusBadge(day, checkIn, checkOut)

        val card = app.column {
            background = app.glass(22)
            pad(16, 16)

            // Status pill + worked duration pill
            put(app.row {
                gravity = Gravity.CENTER_VERTICAL
                put(app.label(statusTitle, 12.5f, Weight.SEMIBOLD, statusTone.ink).apply {
                    background = app.shape(statusTone.background, radius = PILL)
                    pad(11, 5)
                }, WRAP)
                fill(View(app))
                put(app.row {
                    gravity = Gravity.CENTER_VERTICAL
                    background = app.glass(PILL, R.color.glass_inner, R.color.glass_inner)
                    pad(10, 5)
                    put(app.icon(R.drawable.ic_clock, R.color.fiber), 15, 15)
                    put(worked, WRAP, start = 6)
                }, WRAP)
            })

            // Masuk & Pulang cards side by side
            put(app.row {
                isBaselineAligned = false
                val slots = listOf(
                    Triple("Absen masuk", checkIn, R.drawable.ic_enter),
                    Triple("Absen pulang", checkOut, R.drawable.ic_exit),
                )
                slots.forEachIndexed { index, (title, time, iconRes) ->
                    val recorded = time != null
                    val badgeBg = if (index == 0) R.color.ok_soft else R.color.fiber_soft
                    val badgeInk = if (index == 0) R.color.ok else R.color.fiber_dark
                    fill(app.column {
                        background = app.glass(14, R.color.glass_inner, R.color.glass_inner)
                        pad(12, 12)
                        put(app.row {
                            gravity = Gravity.CENTER_VERTICAL
                            put(FrameLayout(app).apply {
                                background = app.shape(badgeBg, radius = 9)
                                addView(app.icon(iconRes, badgeInk), FrameLayout.LayoutParams(app.dp(15), app.dp(15), Gravity.CENTER))
                            }, 26, 26)
                            fill(app.label(title, 12.5f, Weight.MEDIUM, R.color.muted).apply {
                                maxLines = 1
                                ellipsize = TextUtils.TruncateAt.END
                            }, start = 8)
                        })
                        put(app.label(time ?: "--:--", 24f, Weight.SEMIBOLD, if (recorded) R.color.ink else R.color.status_idle), WRAP, top = 8)
                        put(app.row {
                            gravity = Gravity.CENTER_VERTICAL
                            put(app.icon(R.drawable.ic_pin, R.color.muted), 12, 12)
                            fill(app.label(if (recorded) day.text("site") ?: "Tercatat" else "Belum tercatat", 11.5f, color = R.color.muted).apply {
                                maxLines = 1
                                ellipsize = TextUtils.TruncateAt.END
                            }, start = 4)
                        }, top = 4)
                    }, start = if (index == 0) 0 else 10)
                }
            }, top = 14)

            remark(day)?.let { (text, tone) ->
                put(app.notice(text, tone), top = 12)
            }
        }
        content.put(card, top = 10)
        tick(now, worked, checkIn, checkOut)
        showPosition()
    }

    private fun heroStatusBadge(day: JSONObject, checkIn: String?, checkOut: String?): Pair<String, Tone> {
        return when (day.text("status")) {
            "late" -> "Terlambat ${day.optInt("late_minutes")} mnt" to Tone.WARNING
            "leave", "permit" -> (day.text("status_label") ?: "Cuti / Izin") to Tone.INFO
            "absent" -> "Belum absen" to Tone.DANGER
            "off", "holiday" -> (day.text("status_label") ?: "Hari libur") to Tone.INFO
            else -> when {
                checkOut != null -> "Absen selesai" to Tone.OK
                checkIn != null -> "Sedang bekerja" to Tone.OK
                else -> "Siap absen" to Tone.INFO
            }
        }
    }

    /** The clock pill and optional hours worked, updated every second while on screen. */
    private fun tick(now: TextView, worked: TextView? = null, checkIn: String? = null, checkOut: String? = null) {
        val step = object : Runnable {
            override fun run() {
                val time = LocalTime.now()
                now.text = String.format("%02d:%02d:%02d", time.hour, time.minute, time.second)
                if (worked != null && checkIn != null) {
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
            head("Layanan cepat")
            put(app.menuGrid(tiles, animate = fresh))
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

    /** What is worth saying about today, with its tone. */
    private fun remark(day: JSONObject): Pair<String, Tone>? {
        val note = day.text("note")?.let { ": $it" } ?: ""
        return when (day.text("status")) {
            "late" -> "Terlambat ${day.optInt("late_minutes")} menit" to Tone.WARNING
            "leave", "permit" -> "${day.text("status_label")}$note" to Tone.INFO
            "off", "holiday" -> "${day.text("status_label")}$note. Anda tetap bisa absen jika masuk kerja." to Tone.INFO
            "absent" -> "Jam kerja sudah lewat dan Anda belum absen." to Tone.DANGER
            else -> if (day.text("check_out") != null) "Absen hari ini sudah lengkap." to Tone.OK else null
        }
    }

    private fun buttonText(): String = if (action == "check-out") "Absen pulang" else "Absen masuk"

    private fun styleBanner(tone: Tone?, iconRes: Int) {
        val bg = tone?.background ?: R.color.glass_inner
        val ink = tone?.ink ?: R.color.muted
        statusBanner.background = app.shape(bg, R.color.glass_edge, 14)
        statusBanner.setOnClickListener(null)
        statusBanner.isClickable = false
        statusGo.visibility = View.GONE
        statusIcon.setImageResource(iconRes)
        statusIcon.imageTintList = ColorStateList.valueOf(app.getColor(ink))
        place.setTextColor(app.getColor(if (tone == null) R.color.ink else ink))
    }

    /** Say where the phone is and what the button does next. */
    private fun showPosition() {
        val control = button
        if (sending || action == null) {
            return
        }
        closedMessage?.let {
            styleBanner(Tone.WARNING, R.drawable.ic_warn)
            place.text = it
            statusGo.visibility = View.VISIBLE
            statusGo.imageTintList = ColorStateList.valueOf(app.getColor(Tone.WARNING.ink))
            statusBanner.onTap { app.show(CorrectionForm(app, LocalDate.now(), null, null)) }
            control.visibility = View.GONE
            next = null
            return
        }
        control.visibility = View.VISIBLE
        val here = position.current
        val nearest = here?.let { spot -> sites.map { it to spot.distanceTo(it) }.minByOrNull { it.second } }
        val radius = nearest?.first?.optInt("radius") ?: 0
        when {
            sites.isEmpty() -> {
                styleBanner(Tone.WARNING, R.drawable.ic_warn)
                say(control, "Lokasi kerja Anda belum ditetapkan. Hubungi HR.", buttonText(), null)
            }
            !position.allowed -> {
                styleBanner(Tone.WARNING, R.drawable.ic_warn)
                say(control, "Aplikasi perlu lokasi Anda untuk mencatat absen.", "Izinkan lokasi") {
                    asked = true
                    app.requestPermissions(arrayOf(Manifest.permission.ACCESS_FINE_LOCATION, Manifest.permission.ACCESS_COARSE_LOCATION), 1)
                }
            }
            !position.switchedOn -> {
                styleBanner(Tone.WARNING, R.drawable.ic_warn)
                say(control, "Lokasi di ponsel ini sedang mati.", "Nyalakan lokasi") { app.startActivity(Intent(Settings.ACTION_LOCATION_SOURCE_SETTINGS)) }
            }
            nearest == null -> {
                styleBanner(Tone.INFO, R.drawable.ic_pin)
                say(control, "Mencari lokasi Anda. Di dalam gedung bisa perlu waktu lebih lama.", buttonText(), null)
            }
            nearest.second > radius -> {
                styleBanner(Tone.WARNING, R.drawable.ic_warn)
                say(control, "${distance(nearest.second)} dari ${nearest.first.text("name")}. Mendekat sampai $radius m untuk absen.", buttonText(), null)
            }
            else -> {
                styleBanner(Tone.OK, R.drawable.ic_check)
                say(control, "Anda di area ${nearest.first.text("name")}, ${distance(nearest.second)} dari titik absen.", buttonText()) { punch(nearest.first, here) }
            }
        }
    }

    private fun say(control: SwipeAction, message: String, label: String, action: (() -> Unit)?) {
        place.text = message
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
                Triple(totals.optInt("absent").toString(), "Tanpa keterangan", if (totals.optInt("absent") > 0) R.color.danger else R.color.ink),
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
