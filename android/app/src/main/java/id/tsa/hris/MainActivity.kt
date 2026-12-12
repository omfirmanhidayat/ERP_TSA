package id.tsa.hris

import android.app.Activity
import android.content.Context
import android.content.Intent
import android.graphics.Color
import android.graphics.drawable.GradientDrawable
import android.os.Build
import android.os.Bundle
import android.os.Handler
import android.os.Looper
import android.util.Log
import android.view.Gravity
import android.view.View
import android.view.ViewGroup
import android.view.animation.OvershootInterpolator
import android.view.inputmethod.InputMethodManager
import android.widget.FrameLayout
import android.widget.ImageView
import android.widget.LinearLayout
import android.widget.Toast
import androidx.core.graphics.Insets
import androidx.core.view.ViewCompat
import androidx.core.view.WindowCompat
import androidx.core.view.WindowInsetsCompat
import org.json.JSONObject
import java.util.concurrent.Executors

/** Holds the header, the navigation for the user's role, and the screens on top of each other. */
class MainActivity : Activity() {
    val session by lazy { Session(this) }
    val api by lazy { Api(session) }
    val files by lazy { Files(this) }

    /** Attendance waiting for its photo. Survives the camera app pushing this app out of memory. */
    var punch: Bundle? = null

    private val workers = Executors.newFixedThreadPool(3)
    private val main = Handler(Looper.getMainLooper())
    private val screens = ArrayDeque<Screen>()
    private var tabs: List<Tab> = emptyList()
    private var tab: Tab? = null
    private var waiting = 0
    private var resumed = false
    private var bars = Insets.NONE
    private var keyboard = 0
    private var unread = 0
    private var target: String? = null
    private var chatTarget: Pair<Int, String>? = null
    private var chatUnread = 0
    private val poll = object : Runnable {
        override fun run() {
            checkNotices()
            main.postDelayed(this, 60_000)
        }
    }
    private val chatPoll = object : Runnable {
        override fun run() {
            checkChat()
            main.postDelayed(this, 8_000)
        }
    }
    private val hideBubble = Runnable { bubbles.removeAllViews() }

    private lateinit var root: FrameLayout
    private lateinit var bubbles: FrameLayout
    private lateinit var header: LinearLayout
    private lateinit var body: FrameLayout
    private lateinit var dockFrame: FrameLayout
    private lateinit var dockIndicator: View
    private lateinit var navigation: LinearLayout
    private lateinit var chatFab: FrameLayout

    /** What the current page floats just above the navbar, such as the attendance slider on Beranda. */
    private lateinit var accessory: FrameLayout
    private var lastAnimatedTab: Tab? = null

    override fun attachBaseContext(base: Context) {
        java.util.Locale.setDefault(INDONESIAN)
        val configuration = Session.themed(base, android.content.res.Configuration(base.resources.configuration).apply { setLocale(INDONESIAN) })
        super.attachBaseContext(base.createConfigurationContext(configuration))
    }

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        punch = savedInstanceState?.getBundle("punch")
        target = if (savedInstanceState == null) intent?.getStringExtra(Notices.TARGET) else null
        chatTarget = if (savedInstanceState == null) chatOf(intent) else null
        files.restore(savedInstanceState)
        buildFrame()
        if (session.token == null || session.profile == null) {
            show(LoginScreen(this))
        } else {
            enter(Notices.tab(target) ?: savedInstanceState?.getString("tab")?.let { name -> Tab.entries.find { it.name == name } })
            if (target == AppUpdate.TARGET) {
                AppUpdate.install(this)
            }
            target = null
            chatTarget?.let { (id, title) -> openChat(id, title) }
            chatTarget = null
        }
        AppBranding.sync(this) { onBrandingUpdated() }
    }

    /** A tapped notification while the app is already open. */
    override fun onNewIntent(intent: Intent) {
        super.onNewIntent(intent)
        if (session.profile == null) {
            return
        }
        chatOf(intent)?.let { (id, title) ->
            openChat(id, title)
            return
        }
        if (intent.getStringExtra(Notices.TARGET) == AppUpdate.TARGET) {
            AppUpdate.install(this)
            return
        }
        val next = Notices.tab(intent.getStringExtra(Notices.TARGET)) ?: return
        visit(next) { screenFor(next) }
    }

    private fun chatOf(intent: Intent?): Pair<Int, String>? {
        val id = intent?.getIntExtra(Notices.CHAT, 0) ?: 0
        return if (id > 0) id to (intent?.getStringExtra(Notices.CHAT_TITLE) ?: "Chat") else null
    }

    /** The list of chats with the conversation on top, so back leads to the list. */
    fun openChat(id: Int, title: String) {
        if (Chats.open == id) {
            return
        }
        if (screens.lastOrNull() is ConversationScreen && screens.size > 1) {
            back()
        }
        if (screens.lastOrNull() !is ChatsScreen) {
            show(ChatsScreen(this))
        }
        show(ConversationScreen(this, id, title))
    }

    override fun onResume() {
        super.onResume()
        resumed = true
        screens.lastOrNull()?.onShow()
        AppBranding.sync(this) { onBrandingUpdated() }
        refreshProfile()
        main.postDelayed(poll, 60_000)
        main.removeCallbacks(chatPoll)
        main.post(chatPoll)
    }

    override fun onPause() {
        resumed = false
        main.removeCallbacks(poll)
        main.removeCallbacks(chatPoll)
        screens.lastOrNull()?.onHide()
        super.onPause()
    }

    override fun onDestroy() {
        workers.shutdown()
        super.onDestroy()
    }

    override fun onSaveInstanceState(outState: Bundle) {
        super.onSaveInstanceState(outState)
        outState.putString("tab", tab?.name)
        outState.putBundle("punch", punch)
        files.save(outState)
    }

    @Deprecated("The platform activity has no newer result callback")
    override fun onActivityResult(requestCode: Int, resultCode: Int, data: Intent?) {
        if (requestCode == WebScreen.FILES) {
            screens.filterIsInstance<WebScreen>().lastOrNull()?.onFiles(resultCode, data)
        } else {
            files.onResult(requestCode, resultCode, data)
        }
    }

    override fun onRequestPermissionsResult(requestCode: Int, permissions: Array<out String>, grantResults: IntArray) {
        super.onRequestPermissionsResult(requestCode, permissions, grantResults)
        screens.lastOrNull()?.onPermission()
    }

    @Deprecated("The platform activity has no newer back callback on older Android")
    override fun onBackPressed() {
        when {
            screens.lastOrNull()?.onBack() == true -> Unit
            screens.size > 1 -> back()
            tab != null && tab != tabs.first() -> open(tabs.first())
            else -> {
                @Suppress("DEPRECATION")
                super.onBackPressed()
            }
        }
    }

    /** Do slow work away from the screen, then come back with its result. */
    fun <T> background(work: () -> T, done: (Result<T>) -> Unit) {
        val token = session.token
        workers.execute {
            val result = runCatching(work).recoverCatching {
                if (it is ApiException) {
                    throw it
                }
                Log.e("TSA", "Unexpected failure", it)
                throw ApiException("Terjadi kesalahan di aplikasi. Coba lagi.")
            }
            main.post {
                val status = (result.exceptionOrNull() as? ApiException)?.status
                when {
                    isDestroyed -> Unit
                    status == 401 && token != null -> if (session.token == token) leave("Sesi Anda sudah berakhir. Masuk lagi untuk melanjutkan.")
                    else -> done(result)
                }
            }
        }
    }

    /** Show the places this role may open. */
    fun enter(first: Tab? = null) {
        val profile = session.profile ?: return
        tabs = profile.tabs
        waiting = profile.waiting
        unread = profile.unread
        open(tabs.first())
        first?.takeIf { it != tabs.first() }?.let { visit(it) { screenFor(it) } }
        Notices.schedule(this)
        askForNotifications()
        AppUpdate.check(this)
    }

    /** Forget the account on this phone and go back to the login page. */
    fun leave(message: String? = null) {
        Notices.cancel(this)
        PayslipLock.close(this)
        session.close()
        android.webkit.CookieManager.getInstance().removeAllCookies(null)
        punch = null
        chatUnread = 0
        bubbles.removeAllViews()
        tabs = emptyList()
        tab = null
        clear()
        show(LoginScreen(this, message))
    }

    fun open(next: Tab) {
        tab = next
        clear()
        show(screenFor(next))
    }

    fun screenFor(next: Tab): Screen = when (next) {
        Tab.HOME -> HomeScreen(this)
        Tab.SCANNER -> BarcodeScannerScreen(this)
        Tab.ATTENDANCE -> AttendanceScreen(this)
        Tab.REQUESTS -> RequestsScreen(this)
        Tab.PAYSLIPS -> PayslipsScreen(this)
        Tab.TEAM -> TeamScreen(this)
        Tab.APPROVALS -> ApprovalsScreen(this)
        Tab.ASSETS -> AssetsScreen(this)
        Tab.MATERIAL_REQUESTS -> MaterialRequestsScreen(this)
        Tab.MENU -> MenuScreen(this)
        Tab.ACCOUNT -> AccountScreen(this)
    }

    /** Go to a tab, or on top of the current one when this role has no such tab. */
    fun visit(next: Tab, screen: () -> Screen) = if (next in tabs) open(next) else show(screen())

    fun show(screen: Screen) {
        screens.lastOrNull()?.onHide()
        screens.addLast(screen)
        display(screen)
    }

    fun back() {
        hideKeyboard()
        screens.removeLast().onHide()
        display(screens.last())
    }

    fun refreshProfile() {
        if (session.token == null) {
            return
        }
        background({ api.get("/me").getJSONObject("data") }) { result ->
            result.onSuccess {
                session.update(it)
                val profile = session.profile ?: return@onSuccess
                waiting = profile.waiting
                unread = profile.unread
                if (profile.tabs != tabs) {
                    enter()
                } else {
                    drawNavigation()
                    screens.lastOrNull()?.let { drawHeader(it) }
                    screens.lastOrNull()?.onProfile(profile)
                }
            }
        }
        checkNotices()
    }

    /** New notifications go to the shade; the bell shows how many are unread. */
    fun checkNotices() {
        if (session.token == null) {
            return
        }
        background({ Notices.check(this, session, api) }) { result ->
            result.getOrNull()?.let {
                unread = it.optInt("unread")
                screens.lastOrNull()?.let { screen -> drawHeader(screen) }
            }
        }
    }

    /** Unread chats on the chat icon, and a bubble for a message that came in while the app is open. */
    fun checkChat() {
        if (session.token == null || session.profile == null) {
            return
        }
        background({ Notices.checkChat(session, api) }) { result ->
            val data = result.getOrNull() ?: return@background
            val before = chatUnread
            chatUnread = data.optInt("unread")
            val incoming = data.objects("incoming").filter { it.optInt("conversation_id") != Chats.open }
            incoming.lastOrNull()?.let { showBubble(it) }
            if (before != chatUnread) {
                drawChatFab()
            }
        }
    }

    private fun showBubble(message: JSONObject) {
        main.removeCallbacks(hideBubble)
        bubbles.removeAllViews()
        val chatId = message.optInt("conversation_id")
        val card = chatBubble(message) {
            bubbles.removeAllViews()
            openChat(chatId, message.text("title") ?: "Chat")
        }
        bubbles.addView(card, FrameLayout.LayoutParams(FULL, WRAP, Gravity.TOP).apply {
            topMargin = header.height + dp(6)
            leftMargin = bars.left + dp(10)
            rightMargin = bars.right + dp(10)
        })
        card.translationY = -dp(24).toFloat()
        card.alpha = 0f
        card.animate().translationY(0f).alpha(1f).setDuration(180).start()
        main.postDelayed(hideBubble, 5_000)
    }

    /** The bell after the notifications page marked them read. */
    fun markAllRead() {
        unread = 0
    }

    /** Light, dark or the phone's setting. The activity is rebuilt with the new colours. */
    fun applyTheme(choice: String) {
        if (choice != session.theme) {
            session.theme = choice
            recreate()
        }
    }

    private fun askForNotifications() {
        if (Build.VERSION.SDK_INT >= 33 && checkSelfPermission(android.Manifest.permission.POST_NOTIFICATIONS) != android.content.pm.PackageManager.PERMISSION_GRANTED) {
            val store = getSharedPreferences(Session.STORE, MODE_PRIVATE)
            if (!store.getBoolean("asked_notifications", false)) {
                store.edit().putBoolean("asked_notifications", true).apply()
                requestPermissions(arrayOf(android.Manifest.permission.POST_NOTIFICATIONS), 7)
            }
        }
    }

    fun toast(message: String) = Toast.makeText(this, message, Toast.LENGTH_LONG).show()

    private fun clear() {
        hideKeyboard()
        screens.lastOrNull()?.onHide()
        screens.clear()
    }

    private fun display(screen: Screen) {
        body.removeAllViews()
        body.addView(screen.view, FrameLayout.LayoutParams(FULL, FULL))
        (screen.view as? RubberBandScrollView)?.clipToPadding = false
        accessory.removeAllViews()
        screen.floating?.let {
            (it.parent as? ViewGroup)?.removeView(it)
            accessory.addView(it, FrameLayout.LayoutParams(FULL, WRAP))
        }
        drawHeader(screen)
        drawNavigation()
        if (resumed) {
            screen.onShow()
        }
    }

    private fun onBrandingUpdated() {
        screens.lastOrNull()?.let {
            drawHeader(it)
            it.onBranding()
        }
    }

    private fun hideKeyboard() {
        currentFocus?.let { getSystemService(InputMethodManager::class.java).hideSoftInputFromWindow(it.windowToken, 0) }
    }

    private fun buildFrame() {
        // Full-bleed content that scrolls under a floating glass top bar and a floating glass dock, with the Chat FAB
        // bottom-right and, on Beranda, the attendance slider just above the dock.
        Fonts.context = applicationContext
        header = row {
            background = glass(26, R.color.glass_bar)
            elevation = dp(4).toFloat()
            minimumHeight = dp(56)
            // The page's top spacing follows the bar's height, which changes with the name and job title.
            addOnLayoutChangeListener { _, _, _, _, bottom, _, _, _, oldBottom -> if (bottom != oldBottom) post { insetScreen() } }
        }
        body = FrameLayout(this)
        root = FrameLayout(this).apply {
            clipChildren = false
            addView(body, FrameLayout.LayoutParams(FULL, FULL))
            addView(header, FrameLayout.LayoutParams(FULL, WRAP, Gravity.TOP))
        }
        accessory = FrameLayout(this).apply {
            clipChildren = false
            clipToPadding = false
            addOnLayoutChangeListener { _, _, top, _, bottom, _, oldTop, _, oldBottom -> if (bottom - top != oldBottom - oldTop) post { fit() } }
        }
        dockIndicator = View(this).apply {
            background = GradientDrawable().apply {
                setColor(getColor(R.color.fiber_soft))
                cornerRadius = dp(24).toFloat()
            }
        }
        navigation = row {
            gravity = Gravity.CENTER_VERTICAL
            clipChildren = false
        }
        dockFrame = FrameLayout(this).apply {
            clipChildren = false
            clipToPadding = false
            // A frosted capsule: more opaque than the cards so its labels stay readable over whatever scrolls under it.
            background = glass(31, R.color.glass_dock)
            elevation = dp(6).toFloat()
            setPadding(dp(6), dp(5), dp(6), dp(5))
            addView(dockIndicator, FrameLayout.LayoutParams(0, dp(52), Gravity.START or Gravity.CENTER_VERTICAL))
            addView(navigation, FrameLayout.LayoutParams(FULL, dp(52)))
        }
        chatFab = FrameLayout(this).apply {
            clipChildren = false
            clipToPadding = false
        }
        bubbles = FrameLayout(this).apply { clipChildren = false }
        setContentView(FrameLayout(this).apply {
            clipChildren = false
            addView(root, FrameLayout.LayoutParams(FULL, FULL))
            addView(dockFrame, FrameLayout.LayoutParams(FULL, dp(62), Gravity.BOTTOM).apply {
                leftMargin = dp(16)
                rightMargin = dp(16)
            })
            addView(accessory, FrameLayout.LayoutParams(FULL, WRAP, Gravity.BOTTOM).apply {
                leftMargin = dp(16)
                rightMargin = dp(16)
            })
            addView(chatFab, FrameLayout.LayoutParams(dp(58), dp(58), Gravity.BOTTOM or Gravity.END).apply {
                rightMargin = dp(16)
            })
            addView(bubbles, FrameLayout.LayoutParams(FULL, WRAP, Gravity.TOP))
        })

        WindowCompat.setDecorFitsSystemWindows(window, false)
        @Suppress("DEPRECATION")
        window.statusBarColor = Color.TRANSPARENT
        @Suppress("DEPRECATION")
        window.navigationBarColor = Color.TRANSPARENT
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.Q) {
            window.isNavigationBarContrastEnforced = false
        }
        ViewCompat.setOnApplyWindowInsetsListener(root) { _, insets ->
            bars = insets.getInsets(WindowInsetsCompat.Type.systemBars() or WindowInsetsCompat.Type.displayCutout())
            keyboard = insets.getInsets(WindowInsetsCompat.Type.ime()).bottom
            fit()
            WindowInsetsCompat.CONSUMED
        }
    }

    /** Keep clear of the system bars, float the dock cleanly above the gesture bar, and hide it under the keyboard. */
    private fun fit() {
        val typing = keyboard > bars.bottom
        (header.layoutParams as? FrameLayout.LayoutParams)?.let { lp ->
            lp.topMargin = bars.top + dp(8)
            lp.leftMargin = bars.left + dp(12)
            lp.rightMargin = bars.right + dp(12)
            header.layoutParams = lp
        }
        val covered = tabs.isEmpty() || screens.lastOrNull()?.hidesNavigation == true
        val showDock = !covered && !typing
        val dockVisibility = if (showDock) View.VISIBLE else View.GONE
        dockFrame.visibility = dockVisibility
        chatFab.visibility = dockVisibility
        accessory.visibility = if (showDock && accessory.childCount > 0) View.VISIBLE else View.GONE
        (dockFrame.layoutParams as? FrameLayout.LayoutParams)?.let { lp ->
            lp.leftMargin = bars.left + dp(16)
            lp.rightMargin = bars.right + dp(16)
            lp.bottomMargin = bars.bottom + dp(12)
            dockFrame.layoutParams = lp
        }
        val aboveDock = bars.bottom + dp(12 + 62 + 10)
        (accessory.layoutParams as? FrameLayout.LayoutParams)?.let { lp ->
            lp.leftMargin = bars.left + dp(16)
            lp.rightMargin = bars.right + dp(16)
            lp.bottomMargin = aboveDock
            accessory.layoutParams = lp
        }
        (chatFab.layoutParams as? FrameLayout.LayoutParams)?.let { lp ->
            lp.rightMargin = bars.right + dp(16)
            lp.bottomMargin = if (floatingHeight() > 0) aboveDock + floatingHeight() + dp(10) else bars.bottom + dp(86)
            chatFab.layoutParams = lp
        }
        root.setPadding(0, 0, 0, if (typing) keyboard else 0)
        insetScreen()
        val night = (resources.configuration.uiMode and android.content.res.Configuration.UI_MODE_NIGHT_MASK) == android.content.res.Configuration.UI_MODE_NIGHT_YES
        WindowCompat.getInsetsController(window, root).apply {
            isAppearanceLightStatusBars = !night
            isAppearanceLightNavigationBars = !night
        }
    }

    /** Height of what floats above the dock now, or 0 when nothing does. */
    private fun floatingHeight(): Int = if (accessory.visibility == View.VISIBLE) accessory.height else 0

    /**
     * Room for the floating bars. A scrolling page keeps it as padding inside the scroll, so its cards slide under the
     * glass bars; any other page is simply placed below the top bar.
     */
    private fun insetScreen() {
        val screen = screens.lastOrNull() ?: return
        val top = header.bottom + dp(6)
        val scroll = screen.view as? RubberBandScrollView
        if (scroll == null) {
            body.setPadding(0, top, 0, 0)
            return
        }
        body.setPadding(0, 0, 0, 0)
        val floating = floatingHeight()
        scroll.setPadding(0, top, 0, if (screen.hidesNavigation) 0 else dp(156) + if (floating > 0) floating + dp(10) else 0)
    }

    private fun drawHeader(screen: Screen) {
        header.removeAllViews()
        val profile = session.profile
        if (screens.size == 1 && screen is HomeScreen && profile != null) {
            // Beranda opens with who is signed in, as on the attendance card of the design.
            header.put(label(profile.name.trim().split(Regex("\\s+")).take(2).joinToString("") { it.take(1).uppercase() }, 15f, Weight.SEMIBOLD, R.color.chrome_ink).apply {
                gravity = Gravity.CENTER
                background = glass(22, R.color.chrome_tile)
                importantForAccessibility = View.IMPORTANT_FOR_ACCESSIBILITY_NO
            }, 44, 44, start = 16)
            header.fill(column {
                setPadding(0, dp(10), 0, dp(10))
                put(label(profile.name, 17f, Weight.SEMIBOLD, R.color.chrome_ink).apply {
                    maxLines = 1
                    ellipsize = android.text.TextUtils.TruncateAt.END
                    isAccessibilityHeading = true
                })
                put(label(profile.employee?.text("job_title") ?: profile.role, 13f, color = R.color.chrome_muted).apply {
                    maxLines = 1
                    ellipsize = android.text.TextUtils.TruncateAt.END
                }, top = 1)
            }, start = 12)
        } else {
            if (screens.size > 1) {
                header.put(iconButton(R.drawable.ic_left, "Kembali", R.color.chrome_ink) { back() }, 48, 48, start = 4)
            } else {
                header.put(logo(), 57, 32, start = 14)
            }
            header.fill(label(screen.title, 17f, Weight.SEMIBOLD, R.color.chrome_ink).apply {
                maxLines = 1
                ellipsize = android.text.TextUtils.TruncateAt.END
                isAccessibilityHeading = true
                gravity = Gravity.CENTER_VERTICAL
                height = dp(48)
            }, start = if (screens.size > 1) 4 else 12)
        }
        if (screens.size == 1 && tabs.isNotEmpty() && screen !is NotificationsScreen) {
            header.put(FrameLayout(this).apply {
                addView(iconButton(R.drawable.ic_bell, if (unread > 0) "Notifikasi, $unread belum dibaca" else "Notifikasi", R.color.chrome_ink) { show(NotificationsScreen(this@MainActivity)) }, FrameLayout.LayoutParams(dp(48), dp(48)))
                if (unread > 0) {
                    addView(label(if (unread > 9) "9+" else unread.toString(), 10f, Weight.BOLD, R.color.white).apply {
                        background = shape(R.color.danger, radius = 8)
                        gravity = Gravity.CENTER
                        setPadding(dp(4), 0, dp(4), 0)
                        minWidth = dp(16)
                        importantForAccessibility = View.IMPORTANT_FOR_ACCESSIBILITY_NO
                    }, FrameLayout.LayoutParams(WRAP, dp(16), Gravity.TOP or Gravity.END).apply {
                        topMargin = dp(8)
                        marginEnd = dp(8)
                    })
                }
            }, 48, 48)
        }
        if (screen.refreshable) {
            header.put(iconButton(R.drawable.ic_refresh, "Muat ulang", R.color.chrome_muted) {
                screen.load()
                refreshProfile()
            }, 48, 48)
        }
        header.put(View(this), 4, 1)
    }

    private fun drawChatFab() {
        chatFab.removeAllViews()
        if (tabs.isEmpty()) return

        val night = isNightMode()
        val fab = FrameLayout(this).apply {
            background = pressable(
                shape(R.color.primary_fill, R.color.glass_edge, radius = 27),
                shape(R.color.white, radius = 27),
                onDark = !night,
            )
            elevation = dp(12).toFloat()
            contentDescription = if (chatUnread > 0) "Buka Chat, $chatUnread belum dibaca" else "Buka Chat"
            addView(icon(R.drawable.ic_chat, R.color.primary_ink), FrameLayout.LayoutParams(dp(23), dp(23), Gravity.CENTER))
            pressScale()
            onTap {
                if (screens.lastOrNull() !is ChatsScreen) {
                    show(ChatsScreen(this@MainActivity))
                }
            }
        }
        chatFab.addView(fab, FrameLayout.LayoutParams(dp(54), dp(54), Gravity.CENTER))

        if (chatUnread > 0) {
            chatFab.addView(label(if (chatUnread > 99) "99+" else chatUnread.toString(), 10f, Weight.BOLD, R.color.white).apply {
                background = shape(R.color.wa_badge, radius = 9)
                gravity = Gravity.CENTER
                setPadding(dp(5), 0, dp(5), 0)
                minWidth = dp(18)
                elevation = dp(14).toFloat()
            }, FrameLayout.LayoutParams(WRAP, dp(18), Gravity.TOP or Gravity.END))
        }
    }

    private fun drawNavigation() {
        fit()
        drawChatFab()
        navigation.removeAllViews()
        if (tabs.isEmpty()) return

        val activeIndex = tabs.indexOf(tab).coerceAtLeast(0)
        val shouldAnimateMove = lastAnimatedTab != null && lastAnimatedTab != tab
        lastAnimatedTab = tab

        tabs.forEach { item ->
            val active = item == tab
            val ink = if (active) R.color.fiber_dark else R.color.muted
            val badgeCount = when (item) {
                Tab.MENU -> waiting
                Tab.SCANNER -> session.profile?.pendingScanApprovals ?: 0
                else -> 0
            }
            val iconView = icon(item.icon, ink)
            navigation.fill(FrameLayout(this).apply {
                isSelected = active
                background = pressable(null, shape(R.color.white, radius = 24))
                pressScale()
                addView(column {
                    gravity = Gravity.CENTER
                    put(iconView, 21, 21)
                    put(label(item.label, 10.5f, if (active) Weight.SEMIBOLD else Weight.REGULAR, ink).apply {
                        maxLines = 1
                        gravity = Gravity.CENTER
                    }, top = 2)
                }, FrameLayout.LayoutParams(FULL, FULL))
                if (badgeCount > 0) {
                    addView(label(badgeCount.toString(), 9.5f, Weight.BOLD, R.color.navy).apply {
                        background = shape(R.color.amber, radius = 8)
                        gravity = Gravity.CENTER
                        setPadding(dp(4), 0, dp(4), 0)
                        minWidth = dp(15)
                    }, FrameLayout.LayoutParams(WRAP, WRAP, Gravity.TOP or Gravity.CENTER_HORIZONTAL).apply {
                        topMargin = dp(4)
                        marginStart = dp(24)
                    })
                }
                contentDescription = item.label + if (badgeCount > 0) ", $badgeCount menunggu" else ""
                onTap {
                    if (!active || screens.size > 1) {
                        open(item)
                    }
                }
                if (active && shouldAnimateMove) {
                    iconView.scaleX = 0.84f
                    iconView.scaleY = 0.84f
                    iconView.animate().scaleX(1.16f).scaleY(1.16f).setDuration(140)
                        .withEndAction {
                            iconView.animate().scaleX(1f).scaleY(1f).setDuration(170).setInterpolator(OvershootInterpolator(1.6f)).start()
                        }
                        .start()
                }
            })
        }

        dockFrame.post {
            val w = navigation.width
            if (w <= 0 || tabs.isEmpty()) return@post
            val slotW = w.toFloat() / tabs.size
            val targetX = activeIndex * slotW
            dockIndicator.layoutParams = (dockIndicator.layoutParams as FrameLayout.LayoutParams).apply {
                width = slotW.toInt()
            }
            if (shouldAnimateMove) {
                dockIndicator.animate()
                    .translationX(targetX)
                    .setDuration(260)
                    .setInterpolator(OvershootInterpolator(1.05f))
                    .start()
            } else {
                dockIndicator.animate().cancel()
                dockIndicator.translationX = targetX
            }
        }
    }
}
