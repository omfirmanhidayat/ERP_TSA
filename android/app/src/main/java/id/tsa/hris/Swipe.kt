package id.tsa.hris

import android.annotation.SuppressLint
import android.content.Context
import android.graphics.Canvas
import android.graphics.ColorFilter
import android.graphics.Paint
import android.graphics.PixelFormat
import android.graphics.drawable.Drawable
import android.graphics.drawable.GradientDrawable
import android.view.Gravity
import android.view.HapticFeedbackConstants
import android.view.MotionEvent
import android.view.VelocityTracker
import android.view.View
import android.view.animation.OvershootInterpolator
import android.widget.FrameLayout
import android.widget.TextView

/**
 * The attendance control at the top of Beranda: a cobalt glass pill with a white thumb that is slid to the right to
 * check in or out, so a stray touch never records attendance. When the next step is not a punch, such as allowing
 * location, it is a plain tap. Screen readers activate it with a double tap.
 *
 * Sliding is forgiving: the drag may start anywhere on the left half, a release past [COMPLETE_AT] of the track or a
 * quick flick to the right completes it, and changes that arrive while the finger is down (a new GPS fix, a reload)
 * wait until it is lifted instead of pulling the thumb back to the start.
 */
@SuppressLint("ClickableViewAccessibility")
class SwipeAction(context: Context, private var title: String, private val done: () -> Unit) : FrameLayout(context) {
    private val progress = View(context).apply {
        background = context.shape(R.color.swipe_progress, radius = PILL)
        pivotX = 0f
    }
    private val text: TextView = context.label("", 16f, Weight.MEDIUM, R.color.white).apply {
        gravity = Gravity.CENTER
        maxLines = 1
    }
    private val thumb = FrameLayout(context).apply {
        background = context.shape(R.color.white, radius = PILL)
        elevation = context.dp(3).toFloat()
        addView(context.icon(R.drawable.ic_right, R.color.fiber), LayoutParams(context.dp(22), context.dp(22), Gravity.CENTER))
    }
    private val spring = OvershootInterpolator(1.4f)
    private var velocity: VelocityTracker? = null
    private var startX = 0f
    private var armed = false
    private var open = true
    private var completing = false

    /** True while a finger is sliding the thumb; the page holds back redraws until it is lifted. */
    var dragging = false
        private set

    /** Called once the finger is lifted and any change that waited for it has been applied. */
    var settled: (() -> Unit)? = null

    /** Slide to confirm, or a plain tap when false. */
    var swipe = true
        set(value) {
            field = value
            if (!dragging) {
                show()
            }
        }

    init {
        background = android.graphics.drawable.LayerDrawable(arrayOf(
            GradientDrawable(GradientDrawable.Orientation.LEFT_RIGHT, intArrayOf(context.getColor(R.color.swipe_start), context.getColor(R.color.swipe_end))).apply {
                cornerRadius = context.dp(PILL).toFloat()
            },
            context.shape(android.R.color.transparent, R.color.swipe_rim, PILL),
        ))
        minimumHeight = context.dp(60)
        clipChildren = false
        addView(progress, LayoutParams(0, LayoutParams.MATCH_PARENT).apply { setMargins(context.dp(5), context.dp(5), 0, context.dp(5)) })
        addView(text, LayoutParams(FULL, WRAP, Gravity.CENTER_VERTICAL).apply {
            marginStart = context.dp(64)
            marginEnd = context.dp(20)
        })
        addView(thumb, LayoutParams(context.dp(50), context.dp(50), Gravity.CENTER_VERTICAL or Gravity.START).apply { marginStart = context.dp(5) })
        isClickable = true
        isFocusable = true
        accessibilityDelegate = object : AccessibilityDelegate() {
            override fun onInitializeAccessibilityNodeInfo(host: View, info: android.view.accessibility.AccessibilityNodeInfo) {
                super.onInitializeAccessibilityNodeInfo(host, info)
                info.className = android.widget.Button::class.java.name
            }
        }
        setOnClickListener { if (isEnabled) done() }
        // Every animation of the thumb drags the progress glow along with it.
        thumb.animate().setUpdateListener { follow() }
        show()
    }

    private val reach: Float
        get() = (width - thumb.width - context.dp(10)).toFloat().coerceAtLeast(1f)

    /**
     * Always one 60dp pill. The progress glow fills the height, and outside a scrolling page
     * (floating above the navbar) it would otherwise stretch the slider to the whole screen.
     */
    override fun onMeasure(widthMeasureSpec: Int, heightMeasureSpec: Int) {
        super.onMeasure(widthMeasureSpec, MeasureSpec.makeMeasureSpec(context.dp(60), MeasureSpec.EXACTLY))
    }

    override fun onTouchEvent(event: MotionEvent): Boolean {
        if (!isEnabled || completing) {
            return false
        }
        if (!swipe) {
            return super.onTouchEvent(event)
        }
        when (event.actionMasked) {
            MotionEvent.ACTION_DOWN -> {
                if (event.x > width / 2f && event.x > thumb.right + context.dp(24)) {
                    nudge()
                    return false
                }
                dragging = true
                armed = false
                startX = event.x - thumb.translationX
                parent?.requestDisallowInterceptTouchEvent(true)
                velocity?.recycle()
                velocity = VelocityTracker.obtain().apply { addMovement(event) }
                thumb.animate().cancel()
                thumb.animate().scaleX(0.94f).scaleY(0.94f).setInterpolator(null).setDuration(90).start()
            }
            MotionEvent.ACTION_MOVE -> if (dragging) {
                velocity?.addMovement(event)
                thumb.translationX = (event.x - startX).coerceIn(0f, reach)
                follow()
                val ready = thumb.translationX / reach >= COMPLETE_AT
                if (ready != armed) {
                    armed = ready
                    if (ready) {
                        performHapticFeedback(HapticFeedbackConstants.CLOCK_TICK)
                    }
                }
            }
            MotionEvent.ACTION_UP, MotionEvent.ACTION_CANCEL -> if (dragging) {
                velocity?.addMovement(event)
                velocity?.computeCurrentVelocity(1000)
                val speed = (velocity?.xVelocity ?: 0f) / resources.displayMetrics.density
                velocity?.recycle()
                velocity = null
                dragging = false
                thumb.animate().scaleX(1f).scaleY(1f).setInterpolator(null).setDuration(120).start()
                val finish = event.actionMasked == MotionEvent.ACTION_UP && open && completes(thumb.translationX / reach, speed)
                if (finish) {
                    complete()
                } else {
                    reset()
                }
                show()
                settled?.invoke()
            }
        }
        return true
    }

    fun rename(next: String) {
        title = next
        if (!dragging) {
            show()
        }
    }

    /** Whether the next step can be taken now. While a finger is down this waits until it is lifted. */
    fun available(yes: Boolean) {
        open = yes
        if (!dragging) {
            show()
            if (!yes) {
                reset()
            }
        }
    }

    fun busy(message: String?) {
        open = message == null
        isEnabled = message == null
        alpha = if (message == null) 1f else 0.7f
        if (message == null) {
            reset()
        }
        text.text = message ?: words()
        contentDescription = message ?: title
    }

    /** Slide the thumb home, springing slightly past it as it settles. */
    fun reset() {
        completing = false
        armed = false
        thumb.animate().translationX(0f).scaleX(1f).scaleY(1f).setInterpolator(spring).setDuration(380).start()
    }

    private fun complete() {
        completing = true
        performHapticFeedback(HapticFeedbackConstants.LONG_PRESS)
        thumb.animate().translationX(reach).setInterpolator(null).setDuration(140)
            .withEndAction {
                done()
                // The camera or a question may follow; the thumb goes home so the control is ready again afterwards.
                postDelayed({ if (completing) reset() }, 900)
            }
            .start()
    }

    /** Taken off the page mid-animation, the end action never runs: start from home when it comes back. */
    override fun onDetachedFromWindow() {
        super.onDetachedFromWindow()
        thumb.animate().cancel()
        completing = false
        dragging = false
        armed = false
        thumb.translationX = 0f
        thumb.scaleX = 1f
        thumb.scaleY = 1f
        follow()
    }

    /** A short hop of the thumb that shows a touch on the right does nothing: it has to be slid. */
    private fun nudge() {
        if (thumb.translationX != 0f) {
            return
        }
        thumb.animate().translationX(context.dp(18).toFloat()).setDuration(120).setInterpolator(null)
            .withEndAction { thumb.animate().translationX(0f).setInterpolator(spring).setDuration(320).start() }
            .start()
    }

    /** Stretch the glow behind the thumb to where it is now, and fade the words as it travels. */
    private fun follow() {
        val offset = thumb.translationX
        val share = (offset / reach).coerceIn(0f, 1f)
        (progress.layoutParams as LayoutParams).let {
            val target = if (offset > 0f) (thumb.width + offset).toInt() else 0
            if (it.width != target) {
                it.width = target
                progress.layoutParams = it
            }
        }
        text.alpha = 1f - share * 0.85f
    }

    private fun words(): String = if (swipe) "Geser untuk ${title.lowercase()}  »" else title

    private fun show() {
        isEnabled = open
        alpha = if (open) 1f else 0.5f
        thumb.visibility = if (swipe) VISIBLE else GONE
        progress.visibility = if (swipe) VISIBLE else GONE
        (text.layoutParams as? LayoutParams)?.marginStart = context.dp(if (swipe) 64 else 20)
        text.text = words()
        contentDescription = title
    }

    companion object {
        /** A release past this share of the track completes the punch. */
        const val COMPLETE_AT = 0.6f

        /** A flick to the right at least this fast, in dp per second, completes it from [FLICK_FROM] of the track. */
        const val FLICK_SPEED = 900f
        const val FLICK_FROM = 0.25f

        /** Whether letting go at [share] of the track while moving at [speed] dp per second (right is positive) completes it. */
        fun completes(share: Float, speed: Float): Boolean = share >= COMPLETE_AT || (share >= FLICK_FROM && speed >= FLICK_SPEED)
    }
}

/**
 * A card that is swiped left or right to remove it, like a notification on the phone: a red bin shows on the side
 * it uncovers, a release past [DISMISS_AT] of the width or a quick fling sends it off the screen, and the space it
 * leaves closes up before [dismissed] is called. A shorter swipe springs back. Taps on the card still work, and
 * screen readers get a "Hapus" action instead of the gesture.
 */
@SuppressLint("ClickableViewAccessibility")
class SwipeToDismiss(context: Context, private val card: View, radius: Int, private val dismissed: () -> Unit) : FrameLayout(context) {
    private val slop = android.view.ViewConfiguration.get(context).scaledTouchSlop
    private val under = FrameLayout(context).apply {
        background = context.shape(R.color.danger_soft, radius = radius)
        alpha = 0f
    }
    private val binStart = context.icon(R.drawable.ic_trash, R.color.danger)
    private val binEnd = context.icon(R.drawable.ic_trash, R.color.danger)
    private var velocity: VelocityTracker? = null
    private var downX = 0f
    private var downY = 0f
    private var swiping = false
    private var gone = false

    init {
        under.addView(binStart, LayoutParams(context.dp(22), context.dp(22), Gravity.CENTER_VERTICAL or Gravity.START).apply { marginStart = context.dp(22) })
        under.addView(binEnd, LayoutParams(context.dp(22), context.dp(22), Gravity.CENTER_VERTICAL or Gravity.END).apply { marginEnd = context.dp(22) })
        addView(under, LayoutParams(FULL, FULL))
        addView(card, LayoutParams(FULL, WRAP))
        accessibilityDelegate = object : AccessibilityDelegate() {
            override fun onInitializeAccessibilityNodeInfo(host: View, info: android.view.accessibility.AccessibilityNodeInfo) {
                super.onInitializeAccessibilityNodeInfo(host, info)
                info.addAction(android.view.accessibility.AccessibilityNodeInfo.AccessibilityAction(R.id.action_delete, "Hapus"))
            }

            override fun performAccessibilityAction(host: View, action: Int, args: android.os.Bundle?): Boolean {
                if (action == R.id.action_delete) {
                    fling(1f)
                    return true
                }
                return super.performAccessibilityAction(host, action, args)
            }
        }
    }

    override fun onInterceptTouchEvent(event: MotionEvent): Boolean {
        track(event)
        return swiping || (event.actionMasked == MotionEvent.ACTION_MOVE && claim(event))
    }

    override fun onTouchEvent(event: MotionEvent): Boolean {
        if (gone) {
            return false
        }
        track(event)
        when (event.actionMasked) {
            MotionEvent.ACTION_DOWN -> return true
            MotionEvent.ACTION_MOVE -> if (swiping || claim(event)) {
                drag(event.x - downX)
            }
            MotionEvent.ACTION_UP, MotionEvent.ACTION_CANCEL -> {
                if (swiping) {
                    velocity?.computeCurrentVelocity(1000)
                    val speed = (velocity?.xVelocity ?: 0f) / resources.displayMetrics.density
                    val offset = card.translationX
                    val far = kotlin.math.abs(offset) >= width * DISMISS_AT
                    val flung = kotlin.math.abs(speed) >= FLING_SPEED && kotlin.math.sign(speed) == kotlin.math.sign(offset) && kotlin.math.abs(offset) > slop * 2
                    if (event.actionMasked == MotionEvent.ACTION_UP && (far || flung)) {
                        fling(kotlin.math.sign(offset))
                    } else {
                        card.animate().translationX(0f).setInterpolator(OvershootInterpolator(1.2f)).setDuration(300)
                            .setUpdateListener { reveal() }.start()
                    }
                }
                swiping = false
                velocity?.recycle()
                velocity = null
            }
        }
        return true
    }

    private fun track(event: MotionEvent) {
        if (event.actionMasked == MotionEvent.ACTION_DOWN) {
            downX = event.x
            downY = event.y
            swiping = false
            velocity?.recycle()
            velocity = VelocityTracker.obtain()
        }
        velocity?.addMovement(event)
    }

    /** Take the gesture once it is clearly sideways, so a vertical scroll still scrolls the list. */
    private fun claim(event: MotionEvent): Boolean {
        val dx = event.x - downX
        val dy = event.y - downY
        if (!gone && kotlin.math.abs(dx) > slop && kotlin.math.abs(dx) > kotlin.math.abs(dy) * 1.5f) {
            swiping = true
            downX = event.x - card.translationX
            parent?.requestDisallowInterceptTouchEvent(true)
            card.isPressed = false
            card.animate().cancel()
        }
        return swiping
    }

    private fun drag(offset: Float) {
        card.translationX = offset
        reveal()
    }

    private fun reveal() {
        val offset = card.translationX
        under.alpha = (kotlin.math.abs(offset) / (width * DISMISS_AT)).coerceIn(0f, 1f)
        binStart.visibility = if (offset > 0f) VISIBLE else INVISIBLE
        binEnd.visibility = if (offset < 0f) VISIBLE else INVISIBLE
    }

    /** Send the card off towards [direction] (1 right, -1 left), close the gap, then report it removed. */
    private fun fling(direction: Float) {
        if (gone) {
            return
        }
        gone = true
        performHapticFeedback(HapticFeedbackConstants.CONTEXT_CLICK)
        card.animate().translationX((if (direction < 0f) -1f else 1f) * width).setInterpolator(null).setDuration(180)
            .setUpdateListener { reveal() }
            .withEndAction {
                val start = height
                android.animation.ValueAnimator.ofInt(start, 0).apply {
                    duration = 200
                    addUpdateListener {
                        layoutParams = layoutParams.apply { height = it.animatedValue as Int }
                        alpha = (it.animatedValue as Int) / start.toFloat().coerceAtLeast(1f)
                    }
                    addListener(object : android.animation.AnimatorListenerAdapter() {
                        override fun onAnimationEnd(animation: android.animation.Animator) {
                            visibility = GONE
                            dismissed()
                        }
                    })
                    start()
                }
            }
            .start()
    }

    companion object {
        /** A release past this share of the card's width removes it. */
        const val DISMISS_AT = 0.35f

        /** A fling at least this fast, in dp per second, removes it from a short swipe. */
        const val FLING_SPEED = 1000f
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
