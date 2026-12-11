package id.tsa.hris

import android.app.AlertDialog
import android.app.DatePickerDialog
import android.app.TimePickerDialog
import android.content.Context
import android.text.Editable
import android.text.InputType
import android.text.TextWatcher
import android.view.Gravity
import android.view.View
import android.widget.EditText
import android.widget.LinearLayout
import android.widget.TextView
import java.time.LocalDate
import java.time.LocalTime

/** A labelled input. [key] is the name the server uses in its validation messages. */
abstract class Field(context: Context, val key: String, title: String, hint: String? = null) : LinearLayout(context) {
    private val hintView = context.label(hint ?: "", 12.5f, color = R.color.muted)
    private val errorView = context.label("", 12.5f, Weight.MEDIUM, R.color.danger)
    protected val box: LinearLayout = context.row {
        background = context.shape(R.color.surface, R.color.line, 12)
        minimumHeight = context.dp(46)
    }

    /** Share of the line when this input sits to the right of the one before it. */
    var beside = 0f

    /** What to send, or null when empty. */
    abstract val value: String?

    init {
        orientation = VERTICAL
        put(context.label(title, 13f, Weight.SEMIBOLD))
        put(box, top = 4)
        put(hintView, top = 4)
        put(errorView, top = 4)
        hint(hint)
        errorView.visibility = View.GONE
    }

    fun hint(text: String?) {
        hintView.text = text ?: ""
        hintView.visibility = if (text == null) View.GONE else View.VISIBLE
    }

    fun error(message: String?) {
        errorView.text = message ?: ""
        errorView.visibility = if (message == null) View.GONE else View.VISIBLE
        outline(if (message == null) R.color.line else R.color.danger)
    }

    protected fun outline(color: Int) {
        box.background = context.shape(R.color.surface, color, 12)
    }
}

open class TextField(
    context: Context, key: String, title: String, hint: String? = null, lines: Int = 1,
    type: Int = InputType.TYPE_CLASS_TEXT or InputType.TYPE_TEXT_FLAG_CAP_SENTENCES,
) : Field(context, key, title, hint) {
    val input = EditText(context).apply {
        background = null
        textSize = 14f
        setTextColor(context.getColor(R.color.ink))
        setHintTextColor(0xFF76809A.toInt())
        pad(12, 10)
        inputType = if (lines > 1) type or InputType.TYPE_TEXT_FLAG_MULTI_LINE else type
        typeface = face(Weight.REGULAR)
        if (lines > 1) {
            minLines = lines
            gravity = Gravity.TOP
        } else {
            isSingleLine = true
            // isSingleLine removes the dots of a password field, so set the type once more.
            inputType = type
            typeface = face(Weight.REGULAR)
        }
        contentDescription = title
        setOnFocusChangeListener { _, focused -> outline(if (focused) R.color.fiber else R.color.line) }
    }

    override val value: String?
        get() = input.text.toString().trim().ifEmpty { null }

    init {
        box.fill(input)
    }

    /** An icon in front of the text, as on the login page. */
    fun lead(icon: Int) {
        box.gravity = Gravity.CENTER_VERTICAL
        box.addView(context.icon(icon, R.color.muted), 0, LayoutParams(context.dp(18), context.dp(18)).apply { marginStart = context.dp(14) })
        input.setPadding(context.dp(10), input.paddingTop, input.paddingRight, input.paddingBottom)
    }

    /** An eye button that shows or hides a password. */
    fun revealable() {
        val hidden = input.inputType
        lateinit var eye: android.widget.ImageView
        eye = context.iconButton(R.drawable.ic_eye, "Tampilkan kata sandi", R.color.muted) {
            val showing = input.inputType != hidden
            input.inputType = if (showing) hidden else InputType.TYPE_CLASS_TEXT or InputType.TYPE_TEXT_VARIATION_VISIBLE_PASSWORD
            input.typeface = face(Weight.REGULAR)
            input.setSelection(input.text.length)
            eye.setImageResource(if (showing) R.drawable.ic_eye else R.drawable.ic_eye_off)
            eye.contentDescription = if (showing) "Tampilkan kata sandi" else "Sembunyikan kata sandi"
        }
        box.gravity = Gravity.CENTER_VERTICAL
        box.addView(eye, LayoutParams(context.dp(44), context.dp(44)))
    }
}

/** Rupiah with thousands separators while typing. */
class MoneyField(context: Context, key: String, title: String, private val changed: () -> Unit) :
    TextField(context, key, title, type = InputType.TYPE_CLASS_NUMBER) {
    override val value: String?
        get() = input.text.filter { it.isDigit() }.toString().ifEmpty { null }

    init {
        box.addView(context.label("Rp", 14f, color = R.color.muted).apply { setPadding(context.dp(12), 0, 0, 0) }, 0)
        // Dots are put in by the app, so the keypad needs only digits.
        input.keyListener = android.text.method.DigitsKeyListener.getInstance("0123456789.")
        input.setRawInputType(InputType.TYPE_CLASS_NUMBER)
        input.addTextChangedListener(object : TextWatcher {
            override fun beforeTextChanged(text: CharSequence?, start: Int, count: Int, after: Int) = Unit

            override fun onTextChanged(text: CharSequence?, start: Int, before: Int, count: Int) = Unit

            override fun afterTextChanged(text: Editable) {
                val digits = text.filter { it.isDigit() }.trimStart('0').take(10).toString()
                val shown = digits.reversed().chunked(3).joinToString(".").reversed()
                if (shown != text.toString()) {
                    text.replace(0, text.length, shown)
                }
                changed()
            }
        })
    }
}

/** Looks like an input and opens something to choose from. */
abstract class PickField(context: Context, key: String, private val title: String, private val placeholder: String, icon: Int, hint: String? = null) : Field(context, key, title, hint) {
    private val shown: TextView = context.label(placeholder, 14f, color = R.color.muted).apply {
        pad(12, 10)
        maxLines = 1
    }

    init {
        box.fill(shown)
        box.put(context.icon(icon, R.color.muted), 20, 20)
        box.setPadding(0, 0, context.dp(12), 0)
        box.contentDescription = "$title, belum dipilih"
        box.onTap { open() }
    }

    protected abstract fun open()

    protected fun show(text: String?) {
        shown.text = text ?: placeholder
        shown.setTextColor(context.getColor(if (text == null) R.color.muted else R.color.ink))
        box.contentDescription = "$title, " + (text ?: "belum dipilih")
        error(null)
    }
}

class ChoiceField(
    context: Context, key: String, private val title: String, private val options: List<Pair<String, String>>,
    chosen: String? = null, private val changed: (String) -> Unit = {},
) : PickField(context, key, title, "Pilih", R.drawable.ic_down) {
    override var value: String? = null
        private set

    init {
        if (chosen != null) {
            select(options.indexOfFirst { it.first == chosen })
        }
    }

    fun choose(key: String) {
        val idx = options.indexOfFirst { it.first == key }
        if (idx >= 0) select(idx)
    }

    override fun open() {
        AlertDialog.Builder(context).setTitle(title)
            .setSingleChoiceItems(options.map { it.second }.toTypedArray(), options.indexOfFirst { it.first == value }) { dialog, index ->
                select(index)
                changed(options[index].first)
                dialog.dismiss()
            }.show()
    }

    private fun select(index: Int) {
        options.getOrNull(index)?.let {
            value = it.first
            show(it.second)
        }
    }
}

class DateField(
    context: Context, key: String, title: String, date: LocalDate? = null,
    private val earliest: LocalDate? = null, private val latest: LocalDate? = null, private val brief: Boolean = false, private val changed: (LocalDate) -> Unit = {},
) : PickField(context, key, title, "Pilih tanggal", R.drawable.ic_calendar) {
    var date: LocalDate? = null
        private set

    override val value: String?
        get() = date?.toString()

    init {
        set(date)
    }

    fun set(value: LocalDate?) {
        date = value
        show(if (brief) value?.brief() else value?.long())
    }

    override fun open() {
        val start = date ?: LocalDate.now()
        DatePickerDialog(context, { _, year, month, day ->
            val picked = LocalDate.of(year, month + 1, day)
            set(picked)
            changed(picked)
        }, start.year, start.monthValue - 1, start.dayOfMonth).apply {
            val zone = java.time.ZoneId.systemDefault()
            earliest?.let { datePicker.minDate = it.atStartOfDay(zone).toInstant().toEpochMilli() }
            latest?.let { datePicker.maxDate = it.atTime(12, 0).atZone(zone).toInstant().toEpochMilli() }
        }.show()
    }
}

class TimeField(context: Context, key: String, title: String, time: String? = null, private val opensAt: Int = 8) : PickField(context, key, title, "Pilih jam", R.drawable.ic_clock) {
    override var value: String? = null
        private set

    init {
        value = time
        show(time)
    }

    override fun open() {
        val start = value?.let { LocalTime.parse(it) } ?: LocalTime.of(opensAt, 0)
        TimePickerDialog(context, { _, hour, minute ->
            value = "%02d:%02d".format(java.util.Locale.ROOT, hour, minute)
            show(value)
        }, start.hour, start.minute, true).show()
    }
}

/** A photo or PDF to send along. */
class FileField(private val app: MainActivity, key: String, title: String) : PickField(app, key, title, "Ambil foto atau pilih berkas", R.drawable.ic_clip, "JPG, PNG, atau PDF, paling besar 10 MB.") {
    var file: Upload? = null
        private set

    override val value: String?
        get() = file?.name

    override fun open() {
        val options = mutableListOf("Ambil foto", "Pilih berkas")
        if (file != null) {
            options += "Hapus lampiran"
        }
        AlertDialog.Builder(context).setItems(options.toTypedArray()) { _, index ->
            when (index) {
                0 -> app.files.photograph { take(it) }
                1 -> app.files.pick { take(it) }
                else -> {
                    file = null
                    show(null)
                }
            }
        }.show()
    }

    private fun take(result: Result<Upload>) {
        result.onSuccess {
            file = Upload(key, it.name, it.mime, it.bytes)
            show(it.name)
        }.onFailure { error(it.message) }
    }
}

/** A box to tick, such as agreeing to terms. Sends "1" when ticked. */
class CheckField(context: Context, key: String, title: String, text: String) : Field(context, key, title) {
    private val check = android.widget.CheckBox(context).apply {
        this.text = text
        textSize = 13.5f
        setTextColor(context.getColor(R.color.ink))
        typeface = face(Weight.REGULAR)
        buttonTintList = android.content.res.ColorStateList.valueOf(context.getColor(R.color.fiber))
        pad(6, 8)
        setOnCheckedChangeListener { _, _ -> error(null) }
    }

    override val value: String?
        get() = if (check.isChecked) "1" else null

    init {
        box.fill(check)
    }
}

/** Sign with a finger. The drawing is sent as a PNG under [key]. */
class SignatureField(context: Context, key: String, title: String) : Field(context, key, title, "Tanda tangan dengan jari di dalam kotak.") {
    private val pad = SignaturePad(context) { error(null) }

    /** The signature as an upload, or null when nothing was drawn. */
    val file: Upload?
        get() = pad.png()?.let { Upload(key, "tanda-tangan.png", "image/png", it) }

    override val value: String?
        get() = if (pad.isEmpty) null else "ttd"

    init {
        box.orientation = VERTICAL
        box.put(pad, height = context.dp(150))
        box.put(context.row {
            gravity = Gravity.END
            put(context.label("Ulangi", 13f, Weight.SEMIBOLD, R.color.fiber).apply {
                pad(12, 8)
                contentDescription = "Hapus tanda tangan"
                onTap { pad.clear() }
            }, WRAP)
        })
    }
}

private class SignaturePad(context: Context, private val drawn: () -> Unit) : View(context) {
    private val path = android.graphics.Path()
    private val ink = android.graphics.Paint(android.graphics.Paint.ANTI_ALIAS_FLAG).apply {
        color = context.getColor(R.color.navy)
        style = android.graphics.Paint.Style.STROKE
        strokeWidth = context.dp(2).toFloat() + 0.5f
        strokeCap = android.graphics.Paint.Cap.ROUND
        strokeJoin = android.graphics.Paint.Join.ROUND
    }
    private val guide = android.graphics.Paint().apply {
        color = 0xFFDCE1EC.toInt()
        strokeWidth = context.dp(1).toFloat()
    }
    private var lastX = 0f
    private var lastY = 0f

    var isEmpty = true
        private set

    init {
        contentDescription = "Kotak tanda tangan"
        // Always paper white, so the navy ink shows in dark mode as well.
        setBackgroundColor(android.graphics.Color.WHITE)
    }

    override fun onDraw(canvas: android.graphics.Canvas) {
        val baseline = height * 0.78f
        canvas.drawLine(context.dp(16).toFloat(), baseline, width - context.dp(16).toFloat(), baseline, guide)
        canvas.drawPath(path, ink)
    }

    @android.annotation.SuppressLint("ClickableViewAccessibility")
    override fun onTouchEvent(event: android.view.MotionEvent): Boolean {
        when (event.actionMasked) {
            android.view.MotionEvent.ACTION_DOWN -> {
                parent.requestDisallowInterceptTouchEvent(true)
                path.moveTo(event.x, event.y)
                lastX = event.x
                lastY = event.y
            }
            android.view.MotionEvent.ACTION_MOVE -> {
                for (index in 0 until event.historySize) {
                    line(event.getHistoricalX(index), event.getHistoricalY(index))
                }
                line(event.x, event.y)
                if (isEmpty) {
                    isEmpty = false
                    drawn()
                }
            }
            android.view.MotionEvent.ACTION_UP, android.view.MotionEvent.ACTION_CANCEL -> parent.requestDisallowInterceptTouchEvent(false)
        }
        invalidate()
        return true
    }

    private fun line(x: Float, y: Float) {
        path.quadTo(lastX, lastY, (x + lastX) / 2, (y + lastY) / 2)
        lastX = x
        lastY = y
    }

    fun clear() {
        path.reset()
        isEmpty = true
        invalidate()
    }

    /** The strokes on a white background, as PNG bytes. */
    fun png(): ByteArray? {
        if (isEmpty || width == 0 || height == 0) {
            return null
        }
        val bitmap = android.graphics.Bitmap.createBitmap(width, height, android.graphics.Bitmap.Config.ARGB_8888)
        val canvas = android.graphics.Canvas(bitmap)
        canvas.drawColor(android.graphics.Color.WHITE)
        canvas.drawPath(path, ink)
        return java.io.ByteArrayOutputStream().use { stream ->
            bitmap.compress(android.graphics.Bitmap.CompressFormat.PNG, 100, stream)
            bitmap.recycle()
            stream.toByteArray()
        }
    }
}
