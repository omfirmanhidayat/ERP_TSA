package id.tsa.hris

import android.annotation.SuppressLint
import android.content.Context
import android.graphics.Canvas
import android.graphics.ColorFilter
import android.graphics.Paint
import android.graphics.PixelFormat
import android.graphics.drawable.Drawable
import android.view.Gravity
import android.view.MotionEvent
import android.widget.FrameLayout
import android.widget.TextView

/**
 * The attendance control at the bottom of Beranda: an Action Blue pill with a white thumb that is slid to the end
 * to check in or out, so a stray touch never records attendance. When the next step is not a punch, such as
 * allowing location, it is a plain tap. Screen readers activate it with a double tap.
 */
@SuppressLint("ClickableViewAccessibility")
class SwipeAction(context: Context, private var title: String, private val done: () -> Unit) : FrameLayout(context) {
    private val text: TextView = context.label("", 17f, Weight.REGULAR, R.color.white).apply {
        gravity = Gravity.CENTER
        maxLines = 1
    }
    private val thumb = FrameLayout(context).apply {
        background = context.shape(R.color.white, radius = PILL)
        addView(context.icon(R.drawable.ic_right, R.color.fiber), LayoutParams(context.dp(22), context.dp(22), Gravity.CENTER))
    }
    private var startX = 0f
    private var dragging = false

    /** Slide to confirm, or a plain tap when false. */
    var swipe = true
        set(value) {
            field = value
            show()
        }

    init {
        background = context.shape(R.color.fiber, radius = PILL)
        minimumHeight = context.dp(56)
        addView(text, LayoutParams(FULL, WRAP, Gravity.CENTER_VERTICAL).apply {
            marginStart = context.dp(60)
            marginEnd = context.dp(20)
        })
        addView(thumb, LayoutParams(context.dp(48), context.dp(48), Gravity.CENTER_VERTICAL or Gravity.START).apply { marginStart = context.dp(4) })
        isClickable = true
        isFocusable = true
        accessibilityDelegate = object : AccessibilityDelegate() {
            override fun onInitializeAccessibilityNodeInfo(host: android.view.View, info: android.view.accessibility.AccessibilityNodeInfo) {
                super.onInitializeAccessibilityNodeInfo(host, info)
                info.className = android.widget.Button::class.java.name
            }
        }
        setOnClickListener { if (isEnabled) done() }
        show()
    }

    private val reach: Float
        get() = (width - thumb.width - context.dp(8)).toFloat().coerceAtLeast(1f)

    override fun onTouchEvent(event: MotionEvent): Boolean {
        if (!isEnabled) {
            return false
        }
        if (!swipe) {
            return super.onTouchEvent(event)
        }
        when (event.actionMasked) {
            MotionEvent.ACTION_DOWN -> {
                dragging = event.x <= thumb.right + context.dp(12)
                startX = event.x - thumb.translationX
                if (dragging) {
                    parent?.requestDisallowInterceptTouchEvent(true)
                    thumb.animate().scaleX(0.95f).scaleY(0.95f).setDuration(90).start()
                }
                return dragging
            }
            MotionEvent.ACTION_MOVE -> if (dragging) {
                thumb.translationX = (event.x - startX).coerceIn(0f, reach)
                text.alpha = 1f - thumb.translationX / reach * 0.8f
            }
            MotionEvent.ACTION_UP, MotionEvent.ACTION_CANCEL -> if (dragging) {
                dragging = false
                thumb.animate().scaleX(1f).scaleY(1f).setDuration(120).start()
                if (event.actionMasked == MotionEvent.ACTION_UP && thumb.translationX >= reach * 0.85f) {
                    thumb.animate().translationX(reach).setDuration(120).withEndAction { done() }.start()
                } else {
                    reset()
                }
            }
        }
        return true
    }

    fun rename(next: String) {
        title = next
        show()
    }

    fun available(yes: Boolean) {
        isEnabled = yes
        alpha = if (yes) 1f else 0.45f
        if (!yes) {
            reset()
        }
    }

    fun busy(message: String?) {
        isEnabled = message == null
        alpha = if (message == null) 1f else 0.65f
        if (message == null) {
            reset()
        }
        text.text = message ?: words()
        contentDescription = message ?: title
    }

    private fun reset() {
        thumb.animate().translationX(0f).setDuration(160).start()
        text.alpha = 1f
    }

    private fun words(): String = if (swipe) "Geser untuk ${title.lowercase()}" else title

    private fun show() {
        thumb.visibility = if (swipe) VISIBLE else GONE
        (text.layoutParams as? LayoutParams)?.marginStart = context.dp(if (swipe) 60 else 20)
        text.text = words()
        contentDescription = title
    }
}

/** A dark tile across the top of a page, behind the first cards, as tall as [reach]. */
class Band(color: Int) : Drawable() {
    private val paint = Paint().apply { this.color = color }

    var reach = 0
        set(value) {
            field = value
            invalidateSelf()
        }

    override fun draw(canvas: Canvas) {
        if (reach > 0) {
            canvas.drawRect(0f, 0f, bounds.width().toFloat(), reach.toFloat(), paint)
        }
    }

    override fun setAlpha(alpha: Int) = Unit

    override fun setColorFilter(colorFilter: ColorFilter?) = Unit

    @Deprecated("Deprecated in Drawable")
    override fun getOpacity(): Int = PixelFormat.TRANSLUCENT
}
