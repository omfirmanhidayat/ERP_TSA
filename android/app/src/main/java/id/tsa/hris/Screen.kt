package id.tsa.hris

import android.app.AlertDialog
import android.content.Context
import android.view.Gravity
import android.view.MotionEvent
import android.view.View
import android.view.ViewConfiguration
import android.view.animation.OvershootInterpolator
import android.widget.LinearLayout
import android.widget.ScrollView
import android.widget.TextView
import org.json.JSONObject
import kotlin.math.abs

/**
 * ScrollView with smooth iOS-style rubber-band overscroll when pulling past the top or bottom edge,
 * cancelling child taps while pulling and springing back with [OvershootInterpolator] on release.
 */
class RubberBandScrollView(context: Context) : ScrollView(context) {
    private val touchSlop = ViewConfiguration.get(context).scaledTouchSlop
    private val spring = OvershootInterpolator(1.35f)
    private var lastY = 0f
    private var startY = 0f
    private var pullDistance = 0f
    private var pulling = false
    private var cancelledChild = false

    /** A child, such as the attendance slider, has claimed this gesture: no pulling until the finger is lifted. */
    private var childClaimed = false

    init {
        overScrollMode = View.OVER_SCROLL_NEVER
        isVerticalScrollBarEnabled = true
    }

    override fun requestDisallowInterceptTouchEvent(disallowIntercept: Boolean) {
        childClaimed = disallowIntercept
        super.requestDisallowInterceptTouchEvent(disallowIntercept)
    }

    override fun dispatchTouchEvent(ev: MotionEvent): Boolean {
        val child = getChildAt(0) ?: return super.dispatchTouchEvent(ev)
        when (ev.actionMasked) {
            MotionEvent.ACTION_DOWN -> {
                child.animate().cancel()
                if (child.translationY != 0f) {
                    child.translationY = 0f
                }
                startY = ev.y
                lastY = ev.y
                pullDistance = 0f
                pulling = false
                cancelledChild = false
                childClaimed = false
            }

            MotionEvent.ACTION_MOVE -> if (!childClaimed) {
                val dy = ev.y - lastY
                lastY = ev.y
                val movedEnough = abs(ev.y - startY) > touchSlop
                val atTopPullingDown = !canScrollVertically(-1) && dy > 0.5f
                val atBottomPullingUp = !canScrollVertically(1) && dy < -0.5f

                if (pulling || (movedEnough && (atTopPullingDown || atBottomPullingUp))) {
                    pullDistance += dy
                    if (pulling && ((atTopPullingDown.not() && pullDistance > 0f && canScrollVertically(-1)) ||
                            (pullDistance > 0f && dy < 0f && !canScrollVertically(-1) && pullDistance + dy <= 0f) ||
                            (pullDistance < 0f && dy > 0f && !canScrollVertically(1) && pullDistance + dy >= 0f))
                    ) {
                        pulling = false
                        pullDistance = 0f
                        child.translationY = 0f
                        return super.dispatchTouchEvent(ev)
                    }

                    val maxPull = context.dp(104).toFloat()
                    val sign = if (pullDistance >= 0f) 1f else -1f
                    val absPull = abs(pullDistance)
                    child.translationY = sign * maxPull * (1f - 1f / (1f + absPull / (maxPull * 2.1f)))
                    pulling = true

                    if (!cancelledChild) {
                        cancelledChild = true
                        val cancel = MotionEvent.obtain(ev).apply { action = MotionEvent.ACTION_CANCEL }
                        super.dispatchTouchEvent(cancel)
                        cancel.recycle()
                    }
                    return true
                }
            }

            MotionEvent.ACTION_UP, MotionEvent.ACTION_CANCEL -> {
                if (pulling || child.translationY != 0f) {
                    child.animate()
                        .translationY(0f)
                        .setDuration(420)
                        .setInterpolator(spring)
                        .start()
                    val wasPulling = pulling
                    pulling = false
                    pullDistance = 0f
                    cancelledChild = false
                    if (wasPulling) {
                        return true
                    }
                }
            }
        }
        return super.dispatchTouchEvent(ev)
    }
}

/** One page of the app. It loads again every time it comes into view. */
abstract class Screen(protected val app: MainActivity, open val title: String) {
    protected val content: LinearLayout = Page(app, 12)

    private val scroll = RubberBandScrollView(app).apply { addView(content) }

    /** The scrolling page, for a screen that puts something beside it. */
    protected val scrollView: View
        get() = scroll

    private var filled = false

    private var loading = 0

    open val view: View
        get() = scroll

    open val refreshable: Boolean = true

    /** Full-screen pages, such as a chat, cover the bottom navigation. */
    open val hidesNavigation: Boolean = false

    open fun onShow() = load()

    open fun onHide() = Unit

    open fun onPermission() = Unit

    open fun onProfile(profile: Profile) = Unit

    open fun onBranding() = Unit

    /** The back key, before it closes this page. True when the page used it itself. */
    open fun onBack(): Boolean = false

    open fun load() = Unit

    /** Read from the server and draw the page with the answer. An older answer never replaces a newer one. */
    protected fun fetch(path: String, draw: (JSONObject) -> Unit) {
        val turn = ++loading
        if (!filled) {
            content.removeAllViews()
            content.put(app.label("Memuat…", color = R.color.muted).apply { gravity = Gravity.CENTER }, top = 40)
        }
        app.background({ app.api.get(path) }) { result ->
            if (turn != loading) {
                return@background
            }
            result.onSuccess { data ->
                filled = true
                val paint = { redraw { draw(data) } }
                if (holdRedraw) {
                    held = paint
                } else {
                    paint()
                }
            }.onFailure {
                if (filled) {
                    app.toast(it.message ?: "")
                } else {
                    failed(it.message ?: "")
                }
            }
        }
    }

    /** True while a gesture on the page must not be cut off by a redraw, such as sliding the attendance thumb. */
    protected open val holdRedraw: Boolean
        get() = false

    private var held: (() -> Unit)? = null

    /** Draw the answer that arrived while [holdRedraw] was true. */
    protected fun releaseRedraw() {
        held?.also { held = null }?.invoke()
    }

    protected fun redraw(draw: () -> Unit) {
        content.removeAllViews()
        draw()
    }

    /** Next [fetch] starts from an empty page, for another month or day. */
    protected fun restart() {
        filled = false
        load()
    }

    protected fun empty(message: String): View = app.label(message, color = R.color.muted).apply { pad(16, 20) }

    protected fun confirm(title: String, message: String, yes: String, action: () -> Unit) {
        AlertDialog.Builder(app).setTitle(title).setMessage(message).setNegativeButton("Batal", null).setPositiveButton(yes) { _, _ -> action() }.show()
            .findViewById<TextView>(android.R.id.message)?.apply {
                typeface = face(Weight.REGULAR)
                textSize = 14.5f
            }
    }

    protected fun scrollTo(target: View) {
        target.post {
            val place = android.graphics.Rect()
            target.getDrawingRect(place)
            content.offsetDescendantRectToMyCoords(target, place)
            scroll.smoothScrollTo(0, (place.top - app.dp(16)).coerceAtLeast(0))
        }
    }

    private fun failed(message: String) = redraw {
        content.put(app.notice(message, Tone.DANGER))
        content.put(app.button("Coba lagi", icon = R.drawable.ic_refresh) { load() }, top = 12)
    }
}

/** A page with inputs that sends them and shows the server's remarks next to the right input. */
abstract class FormScreen(app: MainActivity, title: String, private val send: String) : Screen(app, title) {
    protected val fields = mutableListOf<Field>()

    private val problem = app.notice("", Tone.DANGER).apply { visibility = View.GONE }

    private var started = false

    override val refreshable = false

    /** Prepare the inputs. Call [ready] when they are in [fields]. */
    protected abstract fun build()

    /** Send the inputs and return the message to show. */
    protected abstract fun submit(): String

    /** Something the app can already see is missing: the input and what to say. */
    protected open fun missing(): Pair<Field, String>? = null

    /** Where to go after sending. */
    protected open fun finished() = app.back()

    override fun load() {
        if (!started) {
            started = true
            build()
        }
    }

    protected fun ready(vararg intro: View) = redraw {
        intro.forEach { content.put(it, bottom = 12) }
        content.put(problem, bottom = 12)
        fields.forEachIndexed { index, field ->
            val next = fields.getOrNull(index + 1)?.takeIf { it.beside > 0f }
            when {
                field.beside > 0f -> Unit
                next == null -> content.put(field, bottom = 13)
                else -> content.put(app.row {
                    gravity = Gravity.TOP
                    put(field, 0, weight = 1f - next.beside)
                    put(next, 0, weight = next.beside, start = 10)
                }, bottom = 13)
            }
        }
        lateinit var button: ActionButton
        button = app.button(send, ButtonKind.PRIMARY) { press(button) }
        content.put(button, top = 4)
    }

    private fun press(button: ActionButton) {
        fields.forEach { it.error(null) }
        problem.visibility = View.GONE
        missing()?.let { (field, message) ->
            field.error(message)
            scrollTo(field)
            return
        }
        button.busy("Mengirim…")
        app.background({ submit() }) { result ->
            button.busy(null)
            result.onSuccess {
                app.toast(it)
                finished()
            }.onFailure { explain(it) }
        }
    }

    private fun explain(failure: Throwable) {
        val remarks = (failure as? ApiException)?.fields ?: emptyMap()
        val marked = fields.filter { it.key in remarks }
        marked.forEach { it.error(remarks[it.key]) }
        val general = remarks.filterKeys { key -> fields.none { it.key == key } }.values.firstOrNull() ?: failure.message.takeIf { remarks.isEmpty() }
        problem.text = general ?: ""
        problem.visibility = if (general == null) View.GONE else View.VISIBLE
        scrollTo(if (general != null) problem else marked.first())
    }
}
