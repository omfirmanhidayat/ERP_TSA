package id.tsa.hris

import java.text.NumberFormat
import java.time.LocalDate
import java.time.format.DateTimeFormatter
import java.util.Locale

val INDONESIAN: Locale = Locale.forLanguageTag("id-ID")

private val DAY: DateTimeFormatter = DateTimeFormatter.ofPattern("EEEE, d MMMM yyyy", INDONESIAN)

private val BRIEF: DateTimeFormatter = DateTimeFormatter.ofPattern("EEE, d MMM yyyy", INDONESIAN)

fun rupiah(value: Double): String = "Rp " + NumberFormat.getIntegerInstance(INDONESIAN).format(value)

fun number(value: Double): String = NumberFormat.getNumberInstance(INDONESIAN).apply { maximumFractionDigits = 1 }.format(value)

fun distance(meters: Float): String = if (meters < 1000) "${meters.toInt()} m" else number(meters / 1000.0) + " km"

fun LocalDate.long(): String = format(DAY)

fun LocalDate.brief(): String = format(BRIEF)
