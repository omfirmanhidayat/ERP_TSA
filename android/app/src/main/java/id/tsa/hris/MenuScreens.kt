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
import android.webkit.CookieManager
import android.webkit.URLUtil
import android.webkit.ValueCallback
import android.webkit.WebChromeClient
import android.webkit.WebResourceError
import android.webkit.WebResourceRequest
import android.webkit.WebView
import android.webkit.WebViewClient
import android.widget.FrameLayout
import org.json.JSONObject

/**
 * Every module page and setting this account may open, as the server lists them from the account's permissions.
 * Pages the app already draws open natively; the rest open the web page inside the app.
 */
class MenuScreen(app: MainActivity) : Screen(app, "Menu") {
    private var chosen = 0

    override val refreshable = false

    override fun onShow() = app.session.profile?.let { draw(it) } ?: Unit

    override fun onProfile(profile: Profile) = draw(profile)

    private fun draw(profile: Profile): Unit = redraw {
        val modules = profile.modules
        content.put(app.label("Menu", 28f, Weight.SEMIBOLD), top = 4)
        content.put(app.label("Semua yang bisa Anda buka sebagai ${profile.role}.", 15f, color = R.color.muted), top = 4, bottom = 4)
        if (profile.shortcuts.isNotEmpty()) {
            content.put(app.panel {
                head("Untuk Anda")
                put(app.menuGrid(profile.shortcuts.map { tab ->
                    val badge = when {
                        tab == Tab.APPROVALS && profile.waiting > 0 -> " (${profile.waiting})"
                        tab == Tab.MATERIAL_REQUESTS && profile.pendingInventoryApprovals > 0 -> " (${profile.pendingInventoryApprovals})"
                        else -> ""
                    }
                    MenuTile(tab.label + badge, tab.icon) { app.show(app.screenFor(tab)) }
                }))
            }, top = 12)
        }
        if (modules.isEmpty()) {
            if (profile.shortcuts.isEmpty()) {
                content.put(empty("Tidak ada menu tambahan untuk akun ini."))
            }
            return@redraw
        }
        chosen = chosen.coerceIn(0, modules.lastIndex)
        content.put(app.label("Modul dan pengaturan", 17f, Weight.SEMIBOLD), top = 18, bottom = 4)
        if (modules.size > 1) {
            content.put(app.tabs(modules.map { it.text("name") ?: "" }, chosen) {
                chosen = it
                draw(profile)
            }, bottom = 4)
        }
        modules[chosen].objects("groups").forEach { group ->
            content.put(app.panel {
                head(group.text("title") ?: "")
                put(app.menuGrid(group.objects("items").map { item ->
                    val name = item.text("label") ?: ""
                    MenuTile(name, menuIcon(item.text("icon")), if (item.text("native") == null) "$name, dibuka dari web" else name) { open(item) }
                }))
            }, top = 12)
        }
        content.put(app.label("Halaman yang belum ada di aplikasi dibuka dari web di dalam aplikasi, dengan akses yang sama seperti di komputer.", 12.5f, color = R.color.muted), top = 14)
    }

    private fun open(item: JSONObject) {
        val tab = when (item.text("native")) {
            "team" -> Tab.TEAM
            "approvals" -> Tab.APPROVALS
            "assets" -> Tab.ASSETS
            "material_requests" -> Tab.MATERIAL_REQUESTS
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
