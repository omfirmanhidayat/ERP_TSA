package id.tsa.hris

import android.annotation.SuppressLint
import android.app.DownloadManager
import android.content.ActivityNotFoundException
import android.content.Intent
import android.content.res.Configuration
import android.net.Uri
import android.os.Build
import android.os.Environment
import android.view.Gravity
import android.view.View
import android.view.animation.DecelerateInterpolator
import android.webkit.CookieManager
import android.webkit.URLUtil
import android.webkit.ValueCallback
import android.webkit.WebChromeClient
import android.webkit.WebResourceError
import android.webkit.WebResourceRequest
import android.webkit.WebView
import android.webkit.WebViewClient
import android.widget.FrameLayout
import android.widget.HorizontalScrollView
import org.json.JSONObject

private fun menuInitials(name: String): String =
    name.trim().split(Regex("\\s+")).filter { it.isNotEmpty() }.take(2).joinToString("") { it.take(1).uppercase() }.ifEmpty { "U" }

/**
 * Every module page and setting this account may open, as the server lists them from the account's permissions.
 * Pages the app already draws open natively; the rest open the web page inside the app.
 */
class MenuScreen(app: MainActivity) : Screen(app, "Menu") {
    private var chosen = 0
    private var lastRenderedKey: String? = null

    override val refreshable = false

    override fun onShow() = app.session.profile?.let { draw(it) } ?: Unit

    override fun onProfile(profile: Profile) = draw(profile)

    private fun draw(profile: Profile) {
        val shouldAnimate = lastRenderedKey != "${profile.username}:${chosen}"
        lastRenderedKey = "${profile.username}:${chosen}"
        redraw {
            val modules = profile.modules
            var cardIndex = 0

            // Top profile header card with avatar & role pill
            val avatar = AvatarView(app, menuInitials(profile.name), 52)
            AvatarLoader.loadSelf(app, profile, avatar)
            val headerCard = app.panel {
                put(app.row {
                    pad(16, 14)
                    put(avatar, 52, 52)
                    fill(app.column {
                        put(app.label(profile.name, 16f, Weight.SEMIBOLD))
                        put(app.row {
                            put(app.label(profile.role, 11.5f, Weight.MEDIUM, R.color.fiber_dark).apply {
                                background = app.shape(R.color.fiber_soft, radius = PILL)
                                pad(8, 2)
                            }, WRAP)
                            profile.employee?.text("number")?.takeIf { it.isNotBlank() }?.let { nip ->
                                put(app.label("· $nip", 12.5f, color = R.color.muted), WRAP, start = 6)
                            }
                        }, top = 4)
                    }, start = 12)
                    put(app.icon(R.drawable.ic_right, R.color.status_idle), 16, 16, start = 6)
                    background = app.pressable(null, app.shape(R.color.white, radius = CARD))
                    pressScale()
                    onTap { app.visit(Tab.ACCOUNT) { AccountScreen(app) } }
                })
            }
            if (shouldAnimate) headerCard.enterStagger(cardIndex++)
            content.put(headerCard, bottom = 14)

            // 1. Self-service tiles for employees
            if (profile.hasEmployee) {
                val personalTiles = buildList {
                    add(MenuTile("Kehadiran", R.drawable.ic_calendar) { app.show(AttendanceScreen(app)) })
                    add(MenuTile("Pengajuan", R.drawable.ic_edit) { app.show(RequestsScreen(app)) })
                    add(MenuTile("Slip Gaji", R.drawable.ic_receipt) { app.show(PayslipsScreen(app)) })
                    if (profile.seesOwnAssets && !profile.seesAssets) {
                        add(MenuTile("Aset Saya", R.drawable.ic_box) { app.show(MyAssetsScreen(app)) })
                    }
                    if (profile.seesInventoryRequests || profile.createsInventoryRequests) {
                        add(MenuTile("Permintaan Barang", R.drawable.ic_box, badge = profile.pendingInventoryApprovals) { app.show(MaterialRequestsScreen(app)) })
                    }
                    profile.employee?.let { emp ->
                        add(MenuTile("Profil & NIK", R.drawable.ic_user) { app.show(PersonalProfileScreen(app, emp)) })
                    }
                    add(MenuTile("Notifikasi", R.drawable.ic_bell, badge = profile.unread) { app.show(NotificationsScreen(app)) })
                }
                val personalPanel = app.panel {
                    head("Layanan Karyawan", profile.employee?.text("unit"))
                    put(app.menuGrid(personalTiles, animate = shouldAnimate))
                }
                if (shouldAnimate) personalPanel.enterStagger(cardIndex++)
                content.put(personalPanel, bottom = 14)
            }

            // 2. Role-specific operational shortcuts (Scanner / Atasan / HR / Warehouse / Finance / Management)
            val isScannerOnly = (profile.canScanBarcode || profile.canApproveScan) &&
                !profile.seesTeam && !profile.seesAssets && !profile.approvesDirectly && modules.isEmpty()

            val roleTiles = buildList {
                if (profile.seesTeam) {
                    add(MenuTile("Tim Saya", R.drawable.ic_users) { app.show(TeamScreen(app)) })
                }
                if (profile.approvesDirectly || profile.seesTeam || profile.waiting > 0) {
                    add(MenuTile("Persetujuan", R.drawable.ic_inbox, badge = profile.waiting) { app.show(ApprovalsScreen(app)) })
                }
                if (profile.seesAssets) {
                    add(MenuTile("Kelola Aset", R.drawable.ic_box, badge = profile.assetRequests) { app.show(AssetsScreen(app)) })
                }
                if (!profile.hasEmployee && (profile.seesInventoryRequests || profile.createsInventoryRequests)) {
                    add(MenuTile("Permintaan Barang", R.drawable.ic_box, badge = profile.pendingInventoryApprovals) { app.show(MaterialRequestsScreen(app)) })
                }
                if (profile.canScanBarcode || profile.canApproveScan) {
                    add(MenuTile("Scanner Barcode", R.drawable.ic_camera, badge = profile.pendingScanApprovals) { app.visit(Tab.SCANNER) { BarcodeScannerScreen(app) } })
                }
            }
            if (roleTiles.isNotEmpty()) {
                val rolePanel = app.panel {
                    head(if (isScannerOnly) "Scanner Gudang" else "Tim & Operasional", profile.role)
                    put(app.menuGrid(roleTiles, animate = shouldAnimate))
                }
                if (shouldAnimate) rolePanel.enterStagger(cardIndex++)
                content.put(rolePanel, bottom = 14)
            }

            if (modules.isEmpty()) {
                if (!profile.hasEmployee && roleTiles.isEmpty()) {
                    content.put(empty("Tidak ada menu tambahan untuk akun ini."))
                }
                val hint = if (isScannerOnly) {
                    "Role Anda berfokus pada Scanner Barcode Gudang. Gunakan tab Scan di dock bawah untuk mulai memindai barang."
                } else {
                    "Tarik ke bawah saat mentok untuk merasakan efek pantulan, atau tekan Beranda / Akun di dock bawah."
                }
                content.put(app.label(hint, 12f, color = R.color.muted), top = 4, bottom = 24)
                return@redraw
            }

            // 3. Web & role modules with animated pill switcher
            chosen = chosen.coerceIn(0, modules.lastIndex)
            content.put(app.label("Modul & Pengaturan", 17f, Weight.SEMIBOLD), top = 6, bottom = 8)
            if (modules.size > 1) {
                val chips = HorizontalScrollView(app).apply {
                    isHorizontalScrollBarEnabled = false
                    addView(app.row {
                        modules.forEachIndexed { idx, mod ->
                            val active = idx == chosen
                            val pill = app.label(mod.text("name") ?: "", 13.5f, if (active) Weight.SEMIBOLD else Weight.MEDIUM, if (active) R.color.primary_ink else R.color.ink).apply {
                                background = app.pressable(
                                    if (active) app.shape(R.color.primary_fill, radius = PILL) else app.shape(R.color.glass, R.color.glass_edge, PILL),
                                    app.shape(R.color.white, radius = PILL),
                                    onDark = active,
                                )
                                pad(14, 7)
                                pressScale()
                                onTap {
                                    if (chosen != idx) {
                                        chosen = idx
                                        draw(profile)
                                    }
                                }
                            }
                            put(pill, WRAP, start = if (idx == 0) 0 else 8)
                        }
                    })
                }
                content.put(chips, bottom = 10)
            }

            val groupContainer = app.column()
            modules[chosen].objects("groups").forEach { group ->
                val groupPanel = app.panel {
                    head(group.text("title") ?: "")
                    put(app.menuGrid(group.objects("items").map { item ->
                        val name = item.text("label") ?: ""
                        MenuTile(name, menuIcon(item.text("icon")), if (item.text("native") == null) "$name, dibuka dari web" else name) { open(item) }
                    }, animate = true))
                }
                groupPanel.enterStagger(cardIndex++)
                groupContainer.put(groupPanel, bottom = 12)
            }
            groupContainer.alpha = 0f
            groupContainer.animate().alpha(1f).setDuration(200).setInterpolator(DecelerateInterpolator()).start()
            content.put(groupContainer)
            content.put(app.label("Menu tanpa badge terbuka langsung di halaman web dalam aplikasi sesuai hak akses ${profile.role}.", 12.5f, color = R.color.muted), top = 6, bottom = 28)
        }
    }

    private fun open(item: JSONObject) {
        val tab = when (item.text("native")) {
            "team" -> Tab.TEAM
            "approvals" -> Tab.APPROVALS
            "assets" -> Tab.ASSETS
            "material_requests" -> Tab.MATERIAL_REQUESTS
            "barcode_scanner" -> Tab.SCANNER
            else -> null
        }
        if (tab != null) {
            app.visit(tab) { app.screenFor(tab) }
        } else {
            app.show(WebScreen(app, item.text("label") ?: "", item.text("path") ?: "/"))
        }
    }
}

/** The drawable for an icon name of the web menu. */
fun menuIcon(name: String?): Int = when (name) {
    "home" -> R.drawable.ic_home
    "users" -> R.drawable.ic_users
    "clock" -> R.drawable.ic_clock
    "list" -> R.drawable.ic_list
    "grid" -> R.drawable.ic_grid
    "edit" -> R.drawable.ic_edit
    "inbox" -> R.drawable.ic_inbox
    "calendar" -> R.drawable.ic_calendar
    "door" -> R.drawable.ic_door
    "moon" -> R.drawable.ic_moon
    "wallet", "bank" -> R.drawable.ic_wallet
    "sliders", "scale" -> R.drawable.ic_sliders
    "building" -> R.drawable.ic_building
    "tag" -> R.drawable.ic_tag
    "pin" -> R.drawable.ic_pin
    "route", "flow" -> R.drawable.ic_flow
    "key" -> R.drawable.ic_key
    "box" -> R.drawable.ic_box
    "camera" -> R.drawable.ic_camera
    "warn" -> R.drawable.ic_warn
    "activity", "trend-down" -> R.drawable.ic_chart
    "arrow-in", "arrow-out", "handover" -> R.drawable.ic_clip
    "receipt" -> R.drawable.ic_receipt
    else -> R.drawable.ic_right
}

/**
 * A page of the web inside the app. It asks the server for a one-time link, which signs this account in to the
 * web view's own session; when that session has ended, the page asks for a new link by itself.
 */
@SuppressLint("SetJavaScriptEnabled")
class WebScreen(app: MainActivity, title: String, private val path: String) : Screen(app, title) {
    private val base = webBase(app.session.server)
    private var started = false
    private var relinked = false
    private var files: ValueCallback<Array<Uri>>? = null

    private val veil = Page(app, 40).apply {
        setBackgroundColor(app.getColor(R.color.mist))
        put(app.label("Memuat…", color = R.color.muted).apply { gravity = Gravity.CENTER })
    }

    private val web = WebView(app).apply {
        settings.javaScriptEnabled = true
        settings.domStorageEnabled = true
        settings.setSupportZoom(true)
        settings.builtInZoomControls = true
        settings.displayZoomControls = false
        settings.allowFileAccess = false
        settings.mediaPlaybackRequiresUserGesture = true
        setBackgroundColor(app.getColor(R.color.mist))
        CookieManager.getInstance().setAcceptCookie(true)
        webViewClient = object : WebViewClient() {
            override fun shouldOverrideUrlLoading(view: WebView, request: WebResourceRequest): Boolean {
                val target = request.url
                if (sameSite(target)) {
                    return false
                }
                runCatching { app.startActivity(Intent(Intent.ACTION_VIEW, target)) }
                return true
            }

            override fun onPageFinished(view: WebView, url: String) {
                if (Uri.parse(url).path == "/login") {
                    if (!relinked) {
                        relinked = true
                        link()
                        return
                    }
                } else {
                    relinked = false
                }
                veil.visibility = View.GONE
            }

            override fun onReceivedError(view: WebView, request: WebResourceRequest, error: WebResourceError) {
                if (request.isForMainFrame) {
                    failed("Halaman tidak bisa dibuka. Periksa koneksi internet Anda.")
                }
            }
        }
        webChromeClient = object : WebChromeClient() {
            override fun onShowFileChooser(view: WebView, callback: ValueCallback<Array<Uri>>, params: FileChooserParams): Boolean {
                files?.onReceiveValue(null)
                files = callback
                return try {
                    @Suppress("DEPRECATION")
                    app.startActivityForResult(params.createIntent(), FILES)
                    true
                } catch (_: ActivityNotFoundException) {
                    files = null
                    false
                }
            }
        }
        setDownloadListener { url, agent, disposition, mime, _ -> download(url, agent, disposition, mime) }
    }

    override val view: View = FrameLayout(app).apply {
        addView(web, FrameLayout.LayoutParams(FULL, FULL))
        addView(veil, FrameLayout.LayoutParams(FULL, FULL))
    }

    override fun onShow() {
        web.onResume()
        if (!started) {
            started = true
            link()
        }
    }

    override fun onHide() {
        web.onPause()
        CookieManager.getInstance().flush()
    }

    /** The refresh button reloads the page; a page that never opened asks for a link again. */
    override fun load() = if (web.url == null) link() else web.reload()

    override fun onBack(): Boolean {
        if (web.canGoBack()) {
            web.goBack()
            return true
        }
        return false
    }

    /** The files picked for an upload field of the page. */
    fun onFiles(result: Int, data: android.content.Intent?) {
        files?.onReceiveValue(WebChromeClient.FileChooserParams.parseResult(result, data))
        files = null
    }

    private fun link() {
        veil.removeAllViews()
        veil.put(app.label("Memuat…", color = R.color.muted).apply { gravity = Gravity.CENTER })
        veil.visibility = View.VISIBLE
        val night = (app.resources.configuration.uiMode and Configuration.UI_MODE_NIGHT_MASK) == Configuration.UI_MODE_NIGHT_YES
        app.background({ app.api.post("/web-link", mapOf("path" to path, "theme" to if (night) "dark" else "light")) }) { result ->
            result.onSuccess { web.loadUrl(base + it.getString("url")) }.onFailure { failed(it.message ?: "") }
        }
    }

    private fun failed(message: String) {
        veil.removeAllViews()
        veil.put(app.notice(message, Tone.DANGER))
        veil.put(app.button("Coba lagi", icon = R.drawable.ic_refresh) {
            relinked = false
            link()
        }, top = 12)
        veil.visibility = View.VISIBLE
    }

    private fun sameSite(target: Uri): Boolean {
        val home = Uri.parse(base)
        return target.scheme == home.scheme && target.host == home.host && target.port == home.port
    }

    /** Excel and PDF files of the page go to Downloads, with this web session's cookies. */
    private fun download(url: String, agent: String, disposition: String?, mime: String?) {
        val name = URLUtil.guessFileName(url, disposition, mime)
        val request = DownloadManager.Request(Uri.parse(url))
            .addRequestHeader("Cookie", CookieManager.getInstance().getCookie(url) ?: "")
            .addRequestHeader("User-Agent", agent)
            .setMimeType(mime)
            .setTitle(name)
            .setNotificationVisibility(DownloadManager.Request.VISIBILITY_VISIBLE_NOTIFY_COMPLETED)
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.Q) {
            request.setDestinationInExternalPublicDir(Environment.DIRECTORY_DOWNLOADS, name)
        } else {
            request.setDestinationInExternalFilesDir(app, Environment.DIRECTORY_DOWNLOADS, name)
        }
        runCatching { app.getSystemService(DownloadManager::class.java).enqueue(request) }
            .onSuccess { app.toast("Mengunduh $name. Lihat notifikasi atau folder Download.") }
            .onFailure { app.toast("File tidak bisa diunduh.") }
    }

    companion object {
        const val FILES = 41

        /** The site's address: the API address without /api/mobile. */
        fun webBase(server: String): String = server.trimEnd('/').removeSuffix("/api/mobile")
    }
}
