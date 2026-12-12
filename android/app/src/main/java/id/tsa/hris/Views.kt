package id.tsa.hris

import android.content.Context
import android.content.res.ColorStateList
import android.content.res.Configuration
import android.graphics.Bitmap
import android.graphics.BitmapFactory
import android.graphics.Canvas
import android.graphics.Color
import android.graphics.Outline
import android.graphics.Paint
import android.graphics.Path
import android.graphics.Typeface
import android.graphics.drawable.Drawable
import android.graphics.drawable.GradientDrawable
import android.graphics.drawable.LayerDrawable
import android.graphics.drawable.RippleDrawable
import android.view.Gravity
import android.view.MotionEvent
import android.view.View
import android.view.ViewOutlineProvider
import android.view.animation.DecelerateInterpolator
import android.view.animation.OvershootInterpolator
import android.view.ViewGroup
import android.widget.FrameLayout
import android.widget.ImageView
import android.widget.LinearLayout
import android.widget.TextView
import java.io.File

/**
 * The web's panels, buttons and rows, built from platform views, in the language of DESIGN.md (the DeepSeek
 * analysis): DM Sans at 400 / 500 with no bold, Montserrat 400 for large figures and titles, glass cards of 16dp
 * over a pale blue sky, glass pills for every button with cobalt kept for the main action, and a soft press:
 * the control dips to 0.96 while a cobalt ripple spreads from the finger, then springs back.
 */

const val FULL = ViewGroup.LayoutParams.MATCH_PARENT
const val WRAP = ViewGroup.LayoutParams.WRAP_CONTENT

/** The 400 / 500 ladder of DM Sans: hierarchy comes from size, so headings stop at 500 and only HEAVY reaches 600. */
enum class Weight(val value: Int) { REGULAR(400), MEDIUM(500), SEMIBOLD(500), BOLD(500), HEAVY(600) }

/** The bundled faces need a context to load; [MainActivity] hands its application context over on start. */
object Fonts {
    var context: Context? = null
}

private val faces = HashMap<String, Typeface>()

private fun bundled(key: String, id: Int, fallbackWeight: Int): Typeface = faces.getOrPut(key) {
    runCatching { Fonts.context!!.resources.getFont(id) }.getOrElse {
        if (android.os.Build.VERSION.SDK_INT >= 28) Typeface.create(Typeface.SANS_SERIF, fallbackWeight, false) else Typeface.SANS_SERIF
    }
}

/** DM Sans at this weight, or the system sans before the fonts can be read. */
fun face(weight: Weight): Typeface = when (weight.value) {
    400 -> bundled("dm400", R.font.dm_sans_400, 400)
    500 -> bundled("dm500", R.font.dm_sans_500, 500)
    else -> bundled("dm600", R.font.dm_sans_600, 600)
}

/** Montserrat for large figures and titles, light even when large. */
fun displayFace(weight: Weight): Typeface =
    if (weight.value >= 600) bundled("mo500", R.font.montserrat_500, 500) else bundled("mo400", R.font.montserrat_400, 400)

/** Corners of a card, and of a pill when given to [Context.shape]. */
const val CARD = 16
const val PILL = 999

enum class Tone(val background: Int, val ink: Int) {
    INFO(R.color.fiber_soft, R.color.fiber_dark),
    WARNING(R.color.amber_soft, R.color.amber_ink),
    DANGER(R.color.danger_soft, R.color.danger),
    OK(R.color.ok_soft, R.color.ok),
}

enum class ButtonKind { PRIMARY, PLAIN, DANGER }

fun Context.dp(value: Int): Int = (value * resources.displayMetrics.density + 0.5f).toInt()

fun Context.column(build: LinearLayout.() -> Unit = {}): LinearLayout = LinearLayout(this).apply {
    orientation = LinearLayout.VERTICAL
    build()
}

fun Context.row(build: LinearLayout.() -> Unit = {}): LinearLayout = LinearLayout(this).apply {
    orientation = LinearLayout.HORIZONTAL
    gravity = Gravity.CENTER_VERTICAL
    build()
}

/** A page column that stays readable on an unfolded phone or tablet. */
class Page(context: Context, private val vertical: Int) : LinearLayout(context) {
    init {
        orientation = VERTICAL
    }

    override fun onMeasure(widthMeasureSpec: Int, heightMeasureSpec: Int) {
        val side = maxOf(context.dp(16), (MeasureSpec.getSize(widthMeasureSpec) - context.dp(560)) / 2)
        setPadding(side, context.dp(vertical), side, context.dp(vertical))
        super.onMeasure(widthMeasureSpec, heightMeasureSpec)
    }
}

/** Add a child with sizes and margins in dp. */
fun LinearLayout.put(view: View, width: Int = FULL, height: Int = WRAP, weight: Float = 0f, top: Int = 0, start: Int = 0, bottom: Int = 0) {
    val size = { value: Int -> if (value > 0) context.dp(value) else value }
    addView(view, LinearLayout.LayoutParams(size(width), size(height), weight).apply {
        topMargin = context.dp(top)
        marginStart = context.dp(start)
        bottomMargin = context.dp(bottom)
    })
}

/** Take the space that the other children leave. */
fun LinearLayout.fill(view: View, start: Int = 0) = put(view, width = 0, weight = 1f, start = start)

fun View.pad(horizontal: Int, vertical: Int) = setPadding(context.dp(horizontal), context.dp(vertical), context.dp(horizontal), context.dp(vertical))

fun Context.label(text: CharSequence, size: Float = 14f, weight: Weight = Weight.REGULAR, color: Int = R.color.ink): TextView = TextView(this).apply {
    this.text = text
    textSize = size
    typeface = if (size >= 22f) displayFace(weight) else face(weight)
    setTextColor(getColor(color))
    setLineSpacing(0f, if (size >= 20f) 1.15f else 1.25f)
    // Large lines tighten by about 2%; text under 18sp keeps normal tracking.
    letterSpacing = if (size >= 18f) -0.02f else 0f
    fontFeatureSettings = "tnum"
}

fun Context.shape(fill: Int, border: Int? = null, radius: Int = 8): GradientDrawable = GradientDrawable().apply {
    setColor(getColor(fill))
    cornerRadius = dp(radius).toFloat()
    border?.let { setStroke(dp(1), getColor(it)) }
}

/**
 * A glass surface over the plain background: a translucent fill that is brighter at the top like a sheen, a white
 * rim just inside the edge, and a faint shade line outside it so the card still reads on a pale part of the sky.
 */
fun Context.glass(radius: Int = CARD, fill: Int = R.color.glass, top: Int = R.color.glass_top): Drawable {
    val corner = dp(radius).toFloat()
    val shade = GradientDrawable().apply {
        cornerRadius = corner
        setStroke(dp(1), getColor(R.color.glass_shade))
    }
    val body = GradientDrawable(GradientDrawable.Orientation.TOP_BOTTOM, intArrayOf(getColor(top), getColor(fill), getColor(fill))).apply {
        cornerRadius = (corner - dp(1)).coerceAtLeast(0f)
        setStroke(dp(1), getColor(R.color.glass_edge))
    }
    return LayerDrawable(arrayOf(shade, body)).apply { setLayerInset(1, dp(1), dp(1), dp(1), dp(1)) }
}

/** A soft cobalt light that spreads from the finger, like the glow under the cursor on the web; white on cobalt. */
fun Context.pressable(content: Drawable?, mask: Drawable, onDark: Boolean = false): RippleDrawable =
    RippleDrawable(ColorStateList.valueOf(if (onDark) 0x40FFFFFF else getColor(R.color.ripple)), content, mask)

private val spring = OvershootInterpolator(2.2f)

/** The system-wide press: the control dips to 0.96 while held, then springs back past its size and settles. */
fun View.pressScale() {
    setOnTouchListener { view, event ->
        when (event.actionMasked) {
            MotionEvent.ACTION_DOWN -> view.animate().scaleX(0.96f).scaleY(0.96f).setInterpolator(null).setDuration(80).start()
            MotionEvent.ACTION_UP, MotionEvent.ACTION_CANCEL -> view.animate().scaleX(1f).scaleY(1f).setInterpolator(spring).setDuration(320).start()
        }
        false
    }
}

fun View.onTap(action: () -> Unit) {
    isClickable = true
    isFocusable = true
    setOnClickListener { action() }
}

/** A glass card: translucent white over the plain canvas with a white rim (smoked glass with a white hairline at night). */
fun Context.panel(build: LinearLayout.() -> Unit): LinearLayout = column {
    background = glass(CARD)
    clipToOutline = true
    setPadding(dp(1), dp(1), dp(1), dp(1))
    build()
}

/** Title strip on top of a panel, with an optional value on the right. */
fun LinearLayout.head(title: String, aside: String? = null) {
    put(context.row {
        pad(16, 12)
        fill(context.label(title, 17f, Weight.SEMIBOLD).apply { isAccessibilityHeading = true })
        aside?.let { put(context.label(it, 14f, color = R.color.muted), WRAP) }
    })
    line()
}

fun LinearLayout.line() = put(View(context).apply { setBackgroundColor(context.getColor(R.color.line_2)) }, height = 1)

fun Context.icon(id: Int, color: Int = R.color.ink): ImageView = ImageView(this).apply {
    setImageResource(id)
    imageTintList = ColorStateList.valueOf(getColor(color))
    importantForAccessibility = View.IMPORTANT_FOR_ACCESSIBILITY_NO
}

fun Context.iconButton(id: Int, description: String, color: Int = R.color.ink, onDark: Boolean = false, action: () -> Unit): ImageView = icon(id, color).apply {
    importantForAccessibility = View.IMPORTANT_FOR_ACCESSIBILITY_YES
    contentDescription = description
    pad(12, 12)
    background = pressable(null, shape(R.color.white, radius = 24), onDark)
    pressScale()
    onTap(action)
}

fun Context.button(text: String, kind: ButtonKind = ButtonKind.PLAIN, icon: Int? = null, action: () -> Unit): ActionButton = ActionButton(this, text, kind, icon, action)

/** A button that can show it is busy, so nothing is sent twice. */
class ActionButton(context: Context, private var title: String, kind: ButtonKind, icon: Int?, action: () -> Unit) : LinearLayout(context) {
    private val text: TextView
    private val symbol: ImageView?

    init {
        val ink = when (kind) {
            ButtonKind.PRIMARY -> R.color.primary_ink
            ButtonKind.PLAIN -> R.color.ink
            ButtonKind.DANGER -> R.color.danger
        }
        // Every button is a pill: the main one filled (cobalt, or white at night), the others glass with a thin edge.
        val face = if (kind == ButtonKind.PRIMARY) context.shape(R.color.primary_fill, radius = PILL) else context.glass(PILL, R.color.pill)
        gravity = Gravity.CENTER
        minimumHeight = context.dp(44)
        pad(if (kind == ButtonKind.PRIMARY) 22 else 18, 6)
        val night = (context.resources.configuration.uiMode and android.content.res.Configuration.UI_MODE_NIGHT_MASK) == android.content.res.Configuration.UI_MODE_NIGHT_YES
        background = context.pressable(face, context.shape(R.color.white, radius = PILL), kind == ButtonKind.PRIMARY && !night)
        symbol = icon?.let { context.icon(it, ink) }
        symbol?.let { put(it, 20, 20) }
        text = context.label(title, 15f, Weight.MEDIUM, ink).apply { gravity = Gravity.CENTER }
        put(text, WRAP, start = if (icon == null) 0 else 8)
        contentDescription = title
        accessibilityDelegate = ButtonRole
        pressScale()
        onTap(action)
    }

    fun busy(message: String?) {
        text.text = message ?: title
        contentDescription = message ?: title
        isEnabled = message == null
        alpha = if (message == null) 1f else 0.65f
    }

    fun rename(next: String, icon: Int) {
        symbol?.setImageResource(icon)
        title = next
        text.text = next
        contentDescription = next
    }

    fun available(yes: Boolean) {
        isEnabled = yes
        alpha = if (yes) 1f else 0.45f
    }
}

private object ButtonRole : View.AccessibilityDelegate() {
    override fun onInitializeAccessibilityNodeInfo(host: View, info: android.view.accessibility.AccessibilityNodeInfo) {
        super.onInitializeAccessibilityNodeInfo(host, info)
        info.className = android.widget.Button::class.java.name
    }
}

fun Context.notice(message: String, tone: Tone): TextView = label(message, 14f, Weight.REGULAR, tone.ink).apply {
    background = shape(tone.background, radius = 12)
    pad(14, 11)
    accessibilityLiveRegion = View.ACCESSIBILITY_LIVE_REGION_POLITE
}

/** One line in a list: what it is on the left, its state on the right. */
fun Context.item(
    title: String, detail: String? = null, value: String? = null, valueColor: Int = R.color.ink, valueDetail: String? = null,
    lead: View? = null, action: (() -> Unit)? = null,
): LinearLayout = row {
    pad(16, 8)
    minimumHeight = dp(50)
    lead?.let { put(it, WRAP, WRAP) }
    fill(column {
        put(label(title, 15f, Weight.SEMIBOLD))
        detail?.takeIf { it.isNotBlank() }?.let { put(label(it, 13.5f, color = R.color.muted), top = 2) }
    }, start = if (lead == null) 0 else 12)
    if (value != null || valueDetail != null) {
        put(column {
            gravity = Gravity.END
            value?.let { put(label(it, 13.5f, Weight.SEMIBOLD, valueColor).apply { gravity = Gravity.END }, WRAP) }
            valueDetail?.let { put(label(it, 13f, color = R.color.muted).apply { gravity = Gravity.END }, WRAP, top = 2) }
        }, WRAP, start = 12)
    }
    action?.let {
        put(icon(R.drawable.ic_right, R.color.status_idle), 16, 16, start = 6)
        background = pressable(null, shape(R.color.white, radius = 0))
        onTap(it)
    }
}

/** A label with its value, for profiles and totals. */
fun Context.fact(name: String, value: String, strong: Boolean = false, nameShare: Float = 1f): LinearLayout = row {
    gravity = Gravity.TOP
    pad(14, 7)
    put(label(name, 13.5f, color = if (strong) R.color.ink else R.color.muted, weight = if (strong) Weight.SEMIBOLD else Weight.REGULAR), 0, weight = nameShare)
    put(label(value, 13.5f, if (strong) Weight.BOLD else Weight.MEDIUM).apply { gravity = Gravity.END }, 0, weight = 2.25f - nameShare, start = 12)
}

fun Context.initials(text: String): TextView = label(text, 13f, Weight.SEMIBOLD, R.color.ink).apply {
    gravity = Gravity.CENTER
    background = shape(R.color.pill, R.color.glass_edge, 18)
    width = dp(36)
    height = dp(36)
    importantForAccessibility = View.IMPORTANT_FOR_ACCESSIBILITY_NO
}

/** Numbers side by side, each above its own label. */
fun Context.figures(values: List<Triple<String, String, Int>>): LinearLayout = row {
    pad(14, 10)
    gravity = Gravity.TOP
    values.forEach { (value, name, color) ->
        fill(column {
            put(label(value, 21f, Weight.SEMIBOLD, color))
            put(label(name, 12f, color = R.color.muted), top = 1)
        })
    }
}

/** Filter tabs with an underline on the chosen one, as on the web. */
fun Context.tabs(names: List<String>, chosen: Int, pick: (Int) -> Unit): View = android.widget.HorizontalScrollView(this).apply {
    isHorizontalScrollBarEnabled = false
    addView(row {
        setPadding(dp(8), 0, dp(8), 0)
        names.forEachIndexed { index, name ->
            put(column {
                setPadding(dp(10), dp(12), dp(10), 0)
                val active = index == chosen
                isSelected = active
                put(label(name, 14f, if (active) Weight.SEMIBOLD else Weight.REGULAR, if (active) R.color.ink else R.color.muted), WRAP)
                put(View(context).apply { setBackgroundColor(if (active) getColor(R.color.fiber) else Color.TRANSPARENT) }, height = 2, top = 10)
                onTap { pick(index) }
            }, WRAP)
        }
    })
}

/** Previous and next around a date or month. */
fun Context.stepper(title: String, hasNext: Boolean, previous: () -> Unit, next: () -> Unit): LinearLayout = row {
    pad(4, 2)
    put(iconButton(R.drawable.ic_left, "Sebelumnya", action = previous), 48, 48)
    fill(label(title, 17f, Weight.SEMIBOLD).apply { gravity = Gravity.CENTER })
    put(iconButton(R.drawable.ic_right, "Berikutnya", action = next).apply {
        isEnabled = hasNext
        alpha = if (hasNext) 1f else 0.25f
    }, 48, 48)
}

/** Shortcuts for new requests, as tiles in the menu grid. */
fun Context.shortcuts(values: List<Triple<String, Int, () -> Unit>>): LinearLayout =
    menuGrid(values.map { (name, drawable, action) -> MenuTile(name, drawable, "Ajukan $name", action = action) })

class MenuTile(val name: String, val icon: Int, val description: String = name, val badge: Int = 0, val action: () -> Unit)

private val entranceEase = DecelerateInterpolator(1.6f)

/** Subtle staggered rise + fade-in animation for glass cards and tiles. */
fun View.enterStagger(index: Int, baseDelay: Long = 0L) {
    alpha = 0f
    translationY = context.dp(12).toFloat()
    animate()
        .alpha(1f)
        .translationY(0f)
        .setStartDelay(baseDelay + index.coerceAtMost(12) * 32L)
        .setDuration(260)
        .setInterpolator(entranceEase)
        .start()
}

/** Icon tiles four to a row, packed close: a glass square with the icon in cobalt, optional badge, its name under it. */
fun Context.menuGrid(tiles: List<MenuTile>, columns: Int = 4, animate: Boolean = false): LinearLayout = column {
    pad(8, 8)
    var tileIndex = 0
    tiles.chunked(columns).forEach { group ->
        put(row {
            gravity = Gravity.TOP
            isBaselineAligned = false
            (0 until columns).forEach { index ->
                val tile = group.getOrNull(index)
                if (tile == null) {
                    fill(View(context))
                    return@forEach
                }
                val currentIdx = tileIndex++
                fill(column {
                    gravity = Gravity.CENTER_HORIZONTAL
                    pad(3, 6)
                    put(FrameLayout(context).apply {
                        clipChildren = false
                        clipToPadding = false
                        addView(FrameLayout(context).apply {
                            background = glass(16, R.color.pill)
                            addView(icon(tile.icon, R.color.fiber_dark), FrameLayout.LayoutParams(dp(22), dp(22), Gravity.CENTER))
                        }, FrameLayout.LayoutParams(dp(50), dp(50), Gravity.CENTER))
                        if (tile.badge > 0) {
                            val badgeText = if (tile.badge > 99) "99+" else tile.badge.toString()
                            addView(label(badgeText, 10f, Weight.HEAVY, R.color.white).apply {
                                background = shape(R.color.danger, radius = PILL)
                                gravity = Gravity.CENTER
                                minimumWidth = dp(18)
                                pad(5, 1)
                            }, FrameLayout.LayoutParams(WRAP, dp(18), Gravity.TOP or Gravity.END))
                        }
                    }, 58, 54)
                    put(label(tile.name, 12f, Weight.MEDIUM, R.color.ink).apply {
                        gravity = Gravity.CENTER
                        maxLines = 2
                    }, top = 4)
                    background = pressable(null, shape(R.color.white, radius = 16))
                    contentDescription = tile.description
                    accessibilityDelegate = ButtonRole
                    pressScale()
                    if (animate) {
                        enterStagger(currentIdx, 30L)
                    }
                    onTap(tile.action)
                })
            }
        })
    }
}

/** Circular avatar view showing initials fallback until the employee profile bitmap loads. */
class AvatarView(context: Context, initialsText: String, sizeDp: Int = 56) : FrameLayout(context) {
    private val sizePx = context.dp(sizeDp)
    private val image: ImageView

    init {
        layoutParams = ViewGroup.LayoutParams(sizePx, sizePx)
        background = context.shape(R.color.fiber_soft, R.color.glass_edge, PILL)
        clipToOutline = true
        outlineProvider = object : ViewOutlineProvider() {
            override fun getOutline(view: View, outline: Outline) {
                outline.setOval(0, 0, view.width, view.height)
            }
        }
        addView(context.label(initialsText, sizeDp * 0.34f, Weight.SEMIBOLD, R.color.fiber_dark).apply {
            gravity = Gravity.CENTER
        }, LayoutParams(FULL, FULL))
        image = ImageView(context).apply {
            scaleType = ImageView.ScaleType.CENTER_CROP
            visibility = View.GONE
        }
        addView(image, LayoutParams(FULL, FULL))
    }

    fun setBitmap(bitmap: Bitmap?) {
        if (bitmap != null) {
            image.setImageBitmap(bitmap)
            image.visibility = View.VISIBLE
        } else {
            image.visibility = View.GONE
        }
    }
}

object AvatarLoader {
    fun loadSelf(app: MainActivity, profile: Profile, target: AvatarView) {
        if (!profile.hasPhoto) {
            target.setBitmap(null)
            return
        }
        val stamp = profile.photoStamp.ifBlank { "1" }
        val dir = File(app.cacheDir, "avatars").apply { mkdirs() }
        val cached = dir.listFiles()?.firstOrNull { it.name.startsWith("me_${stamp}.") }
        if (cached != null) {
            BitmapFactory.decodeFile(cached.path)?.let {
                target.setBitmap(it)
                return
            }
        }
        app.background({
            dir.listFiles()?.forEach { it.delete() }
            val (file, _) = app.api.download("/profile/photo", dir, "me_${stamp}")
            BitmapFactory.decodeFile(file.path)
        }) { result ->
            result.onSuccess { bmp ->
                if (bmp != null) {
                    target.setBitmap(bmp)
                }
            }
        }
    }

    fun clearSelf(context: Context) {
        File(context.cacheDir, "avatars").listFiles()?.forEach { it.delete() }
    }
}

fun statusColor(status: String?): Int = when (status) {
    "present" -> R.color.status_present
    "late" -> R.color.amber_ink
    "absent" -> R.color.danger
    "leave", "permit" -> R.color.fiber_dark
    else -> R.color.muted
}

/** Fibre lines on navy, the same drawing as the web login page. */
class FiberBand(context: Context) : FrameLayout(context) {
    private val paint = Paint(Paint.ANTI_ALIAS_FLAG).apply { style = Paint.Style.STROKE }
    private val lines = listOf(
        floatArrayOf(-.02f, 1f, .20f, .90f, .42f, .42f, 1f, .10f) to 0xFF24316A.toInt(),
        floatArrayOf(-.02f, .94f, .27f, .84f, .47f, .60f, 1f, .34f) to 0xFF315ED4.toInt(),
        floatArrayOf(.10f, 1.05f, .35f, .90f, .58f, .74f, 1f, .56f) to 0xFF2B4590.toInt(),
        floatArrayOf(.25f, 1.05f, .47f, .92f, .68f, .84f, 1f, .76f) to 0xFF24316A.toInt(),
    )

    init {
        setBackgroundColor(context.getColor(R.color.navy))
        setWillNotDraw(false)
    }

    override fun onDraw(canvas: Canvas) {
        super.onDraw(canvas)
        val w = width.toFloat()
        val h = height.toFloat()
        lines.forEachIndexed { index, (p, color) ->
            paint.color = color
            paint.strokeWidth = context.dp(if (index == 1) 3 else 2).toFloat()
            canvas.drawPath(Path().apply {
                moveTo(p[0] * w, p[1] * h)
                cubicTo(p[2] * w, p[3] * h, p[4] * w, p[5] * h, p[6] * w, p[7] * h)
            }, paint)
        }
    }
}

fun Context.isNightMode(): Boolean =
    (resources.configuration.uiMode and Configuration.UI_MODE_NIGHT_MASK) == Configuration.UI_MODE_NIGHT_YES

fun ImageView.applyBrandLogo(onDark: Boolean = false) {
    val cached = AppBranding.logoBitmap(context, onDark || context.isNightMode())
    if (cached != null) {
        setImageBitmap(cached)
    } else {
        setImageResource(if (onDark) R.drawable.logo_tsa_dark else R.drawable.logo_tsa)
    }
    scaleType = ImageView.ScaleType.FIT_CENTER
    adjustViewBounds = true
    contentDescription = AppBranding.appName(context)
}

/**
 * The company logo on a transparent background, so it sits on the page instead of on a white card.
 * Uses the cached logo synced from the superuser portal when available, falling back to bundled assets.
 */
fun Context.logo(onDark: Boolean = false): ImageView = ImageView(this).apply {
    applyBrandLogo(onDark)
}
