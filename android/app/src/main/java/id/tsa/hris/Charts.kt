package id.tsa.hris

import android.animation.ValueAnimator
import android.content.Context
import android.graphics.Canvas
import android.graphics.Paint
import android.graphics.Path
import android.graphics.RectF
import android.view.View
import android.view.ViewGroup
import android.view.animation.DecelerateInterpolator
import android.widget.LinearLayout
import android.widget.TextView

/** The dashboard's charts and entrances. The system's animation setting switches all of them off. */

/** One column of a chart: its label, and the stacked parts from the bottom up. */
class Bar(val label: String, val parts: List<Pair<Float, Int>>, val value: String? = null)

private fun View.grow(duration: Long, delay: Long = 0, step: (Float) -> Unit) {
    if (!ValueAnimator.areAnimatorsEnabled()) {
        step(1f)
        return
    }
    step(0f)
    ValueAnimator.ofFloat(0f, 1f).apply {
        this.duration = duration
        startDelay = delay
        interpolator = DecelerateInterpolator(1.6f)
        addUpdateListener { step(it.animatedValue as Float) }
        addOnAttachStateChangeListener(object : View.OnAttachStateChangeListener {
            override fun onViewAttachedToWindow(v: View) = Unit

            override fun onViewDetachedFromWindow(v: View) = cancel()
        })
        start()
    }
}

/** Stacked columns with a label under each, growing from the baseline. */
class BarChart(context: Context, private val bars: List<Bar>, private val peak: Float, animate: Boolean) : View(context) {
    private val fill = Paint(Paint.ANTI_ALIAS_FLAG)
    private val line = Paint().apply { color = context.getColor(R.color.line_2) }
    private val ink = Paint(Paint.ANTI_ALIAS_FLAG).apply {
        color = context.getColor(R.color.muted)
        textSize = 11f * resources.displayMetrics.scaledDensityCompat
        typeface = face(Weight.MEDIUM)
        textAlign = Paint.Align.CENTER
    }
    private val shape = Path()
    private val box = RectF()
    private var shown = 1f

    init {
        if (animate) {
            grow(700, 120) {
                shown = it
                invalidate()
            }
        }
    }

    override fun onMeasure(widthMeasureSpec: Int, heightMeasureSpec: Int) = setMeasuredDimension(MeasureSpec.getSize(widthMeasureSpec), context.dp(132))

    override fun onDraw(canvas: Canvas) {
        val floor = height - ink.textSize - context.dp(8)
        val ceiling = ink.textSize + context.dp(6)
        val slot = width.toFloat() / bars.size
        val half = minOf(slot * 0.3f, context.dp(13).toFloat())
        val gap = context.dp(1).toFloat()
        val radius = context.dp(4).toFloat()
        canvas.drawRect(0f, floor, width.toFloat(), floor + gap, line)
        bars.forEachIndexed { index, bar ->
            val middle = slot * (index + 0.5f)
            val total = bar.parts.sumOf { it.first.toDouble() }.toFloat()
            val reach = ((shown * (1 + index * 0.06f)).coerceAtMost(1f))
            val top = floor - (floor - ceiling) * (total / peak) * reach
            if (total > 0f) {
                canvas.save()
                box.set(middle - half, top, middle + half, floor)
                shape.reset()
                shape.addRoundRect(box, floatArrayOf(radius, radius, radius, radius, 0f, 0f, 0f, 0f), Path.Direction.CW)
                canvas.clipPath(shape)
                var bottom = floor
                bar.parts.filter { it.first > 0f }.forEach { (value, color) ->
                    val size = (floor - top) * value / total
                    fill.color = context.getColor(color)
                    canvas.drawRect(middle - half, bottom - size, middle + half, bottom - if (bottom == floor) 0f else gap, fill)
                    bottom -= size
                }
                canvas.restore()
                bar.value?.let { canvas.drawText(it, middle, top - context.dp(4), ink) }
            }
            canvas.drawText(bar.label, middle, height - context.dp(3).toFloat(), ink)
        }
    }
}

/** A ring of shares with a percentage in the middle. */
class Ring(context: Context, private val parts: List<Pair<Int, Int>>, private val percent: Int, animate: Boolean) : View(context) {
    private val stroke = context.dp(11).toFloat()
    private val arc = Paint(Paint.ANTI_ALIAS_FLAG).apply {
        style = Paint.Style.STROKE
        strokeWidth = stroke
    }
    private val ink = Paint(Paint.ANTI_ALIAS_FLAG).apply {
        color = context.getColor(R.color.ink)
        textSize = 20f * resources.displayMetrics.scaledDensityCompat
        typeface = face(Weight.BOLD)
        textAlign = Paint.Align.CENTER
    }
    private var shown = 1f

    init {
        if (animate) {
            grow(800, 150) {
                shown = it
                invalidate()
            }
        }
    }

    override fun onDraw(canvas: Canvas) {
        val inset = stroke / 2
        val total = parts.sumOf { it.first }.coerceAtLeast(1)
        arc.color = context.getColor(R.color.mist)
        canvas.drawOval(inset, inset, width - inset, height - inset, arc)
        var start = -90f
        val visible = parts.filter { it.first > 0 }
        visible.forEach { (count, color) ->
            val sweep = 360f * count / total * shown
            arc.color = context.getColor(color)
            canvas.drawArc(inset, inset, width - inset, height - inset, start, (sweep - if (visible.size > 1) 3f else 0f).coerceAtLeast(1f), false, arc)
            start += sweep
        }
        canvas.drawText("${(percent * shown).toInt()}%", width / 2f, height / 2f - (ink.ascent() + ink.descent()) / 2, ink)
    }
}

private val android.util.DisplayMetrics.scaledDensityCompat: Float
    get() = android.util.TypedValue.applyDimension(android.util.TypedValue.COMPLEX_UNIT_SP, 1f, this)

/** Small cards two by two: a name, a number that counts up, and a remark. */
fun Context.stats(values: List<Stat>, animate: Boolean): LinearLayout = column {
    values.chunked(2).forEachIndexed { line, pair ->
        put(row {
            isBaselineAligned = false
            pair.forEachIndexed { index, stat ->
                fill(panel {
                    pad(14, 11)
                    put(row {
                        fill(label(stat.name, 12.5f, color = R.color.muted).apply { maxLines = 1 })
                        put(icon(stat.icon, R.color.fiber), 16, 16)
                    })
                    put(row {
                        val digits = label(number(stat.value), 22f, Weight.BOLD)
                        put(digits, WRAP)
                        stat.unit?.let { put(label(it, 13f, Weight.SEMIBOLD, R.color.muted), WRAP, start = 5) }
                        if (animate && stat.value > 0) {
                            digits.count(stat.value)
                        }
                    }, top = 2)
                    put(label(stat.note, 12f, color = R.color.muted).apply { maxLines = 1 })
                    stat.action?.let { onTap(it) }
                }, start = if (index == 0) 0 else 10)
            }
        }, top = if (line == 0) 0 else 10)
    }
}

class Stat(val name: String, val icon: Int, val value: Double, val unit: String?, val note: String, val action: (() -> Unit)? = null)

private fun TextView.count(goal: Double) {
    val whole = goal % 1.0 == 0.0
    grow(650, 80) { text = number(if (it == 1f) goal else if (whole) (goal * it).toInt().toDouble() else goal * it) }
}

/** Let the panels of a page come up one after the other. */
fun ViewGroup.rise() {
    if (!ValueAnimator.areAnimatorsEnabled()) {
        return
    }
    for (index in 0 until childCount) {
        getChildAt(index).apply {
            alpha = 0f
            translationY = context.dp(10).toFloat()
            animate().alpha(1f).translationY(0f).setStartDelay(index * 35L).setDuration(260).setInterpolator(DecelerateInterpolator()).start()
        }
    }
}
