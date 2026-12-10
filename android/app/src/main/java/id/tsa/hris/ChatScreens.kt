package id.tsa.hris

import android.app.AlertDialog
import android.content.Context
import android.graphics.Color
import android.graphics.drawable.GradientDrawable
import android.os.Handler
import android.os.Looper
import android.text.Editable
import android.text.InputType
import android.text.TextUtils
import android.text.TextWatcher
import android.view.Gravity
import android.view.View
import android.widget.EditText
import android.widget.FrameLayout
import android.widget.ImageView
import android.widget.LinearLayout
import android.widget.ScrollView
import android.widget.TextView
import org.json.JSONObject

/**
 * Chat like WhatsApp: the list of chats, a conversation with bubbles and ticks, new chats, groups and broadcast lists.
 * The same endpoints as the web page; new messages come by asking the server every few seconds.
 */
object Chats {
    /** Whether this account may send broadcasts, from the last list it received. */
    var canBroadcast = false

    /** The conversation on screen, so its messages do not also pop up as a bubble. */
    var open: Int? = null

    fun color(hex: String?): Int = runCatching { Color.parseColor(hex) }.getOrDefault(0xFF00A884.toInt())
}

private fun circle(color: Int) = GradientDrawable().apply {
    shape = GradientDrawable.OVAL
    setColor(color)
}

/** A round picture with initials, or with an icon for groups and broadcast lists. */
fun Context.chatAvatar(initials: String, color: Int, size: Int = 48, symbol: Int? = null): View = if (symbol != null) {
    FrameLayout(this).apply {
        background = circle(color)
        addView(icon(symbol, R.color.white), FrameLayout.LayoutParams(dp(size / 2), dp(size / 2), Gravity.CENTER))
        importantForAccessibility = View.IMPORTANT_FOR_ACCESSIBILITY_NO
    }
} else {
    label(initials, size * 0.31f, Weight.BOLD, R.color.white).apply {
        gravity = Gravity.CENTER
        background = circle(color)
        importantForAccessibility = View.IMPORTANT_FOR_ACCESSIBILITY_NO
    }
}

private fun Context.avatarOf(chat: JSONObject, size: Int = 48): View = when (chat.text("type")) {
    "group" -> chatAvatar("", Chats.color(chat.text("color")), size, R.drawable.ic_users)
    "broadcast" -> chatAvatar("", getColor(R.color.wa_green), size, R.drawable.ic_megaphone)
    else -> chatAvatar(chat.text("initials") ?: "?", Chats.color(chat.text("color")), size)
}

private fun Context.tick(status: String?): ImageView? = when (status) {
    "sent" -> icon(R.drawable.ic_tick, R.color.wa_muted)
    "delivered" -> icon(R.drawable.ic_ticks, R.color.wa_muted)
    "read" -> icon(R.drawable.ic_ticks, R.color.wa_tick)
    "pending" -> icon(R.drawable.ic_clock, R.color.wa_muted)
    else -> null
}

private fun Context.searchBox(hint: String, changed: (String) -> Unit): LinearLayout = row {
    background = shape(R.color.wa_panel, radius = 20)
    setPadding(dp(14), 0, dp(10), 0)
    put(icon(R.drawable.ic_search, R.color.wa_muted), 18, 18)
    fill(EditText(context).apply {
        background = null
        this.hint = hint
        textSize = 15f
        isSingleLine = true
        setTextColor(getColor(R.color.wa_text))
        setHintTextColor(getColor(R.color.wa_muted))
        typeface = face(Weight.REGULAR)
        contentDescription = hint
        addTextChangedListener(object : TextWatcher {
            override fun beforeTextChanged(text: CharSequence?, start: Int, count: Int, after: Int) = Unit
            override fun onTextChanged(text: CharSequence?, start: Int, before: Int, count: Int) = Unit
            override fun afterTextChanged(text: Editable) = changed(text.toString().trim())
        })
    }, start = 8)
}

/** Repeats a load while the screen is in view. */
private class Ticker(private val every: Long, private val action: () -> Unit) {
    private val main = Handler(Looper.getMainLooper())
    private val run = object : Runnable {
        override fun run() {
            action()
            main.postDelayed(this, every)
        }
    }

    fun start() {
        main.removeCallbacks(run)
        main.postDelayed(run, every)
    }

    fun stop() = main.removeCallbacks(run)
}

/** The list of chats, newest first, with unread counts. */
class ChatsScreen(app: MainActivity) : Screen(app, "Chat") {
    private var filter = "all"
    private var query = ""
    private var chats: List<JSONObject> = emptyList()
    private val ticker = Ticker(5000) { load() }
    private val list = app.column()

    private val fab = FrameLayout(app).apply {
        background = circle(app.getColor(R.color.wa_green))
        elevation = app.dp(6).toFloat()
        addView(app.icon(R.drawable.ic_chat, R.color.white), FrameLayout.LayoutParams(app.dp(26), app.dp(26), Gravity.CENTER))
        contentDescription = "Chat baru"
        onTap { app.show(NewChatScreen(app)) }
    }

    override val view: View by lazy {
        FrameLayout(app).apply {
            setBackgroundColor(app.getColor(R.color.surface))
            addView(base(), FrameLayout.LayoutParams(FULL, FULL))
            addView(fab, FrameLayout.LayoutParams(app.dp(56), app.dp(56), Gravity.BOTTOM or Gravity.END).apply {
                marginEnd = app.dp(18)
                bottomMargin = app.dp(18)
            })
        }
    }

    override val refreshable = false
    override val hidesNavigation = true

    private fun base(): View = super.view

    override fun onShow() {
        super.onShow()
        ticker.start()
    }

    override fun onHide() = ticker.stop()

    override fun load() = fetch("/chat/conversations") { data ->
        chats = data.objects("data")
        Chats.canBroadcast = data.optBoolean("can_broadcast")
        content.put(app.searchBox("Cari chat") {
            query = it
            drawList()
        }, height = 42)
        content.put(app.row {
            val names = listOfNotNull("all" to "Semua", "unread" to "Belum dibaca", "group" to "Grup", ("broadcast" to "Broadcast").takeIf { Chats.canBroadcast })
            names.forEach { (key, name) ->
                val active = key == filter
                put(app.label(name, 13.5f, if (active) Weight.SEMIBOLD else Weight.MEDIUM, if (active) R.color.wa_green_dark else R.color.wa_muted).apply {
                    background = app.shape(if (active) R.color.wa_chip else R.color.wa_panel, radius = 16)
                    pad(12, 6)
                    onTap {
                        filter = key
                        restart()
                    }
                }, WRAP, start = if (key == "all") 0 else 8)
            }
        }, top = 10, bottom = 6)
        content.put(list)
        drawList()
    }

    private fun drawList() {
        list.removeAllViews()
        val shown = chats.filter { chat ->
            when (filter) {
                "unread" -> chat.optInt("unread") > 0
                "group" -> chat.text("type") == "group"
                "broadcast" -> chat.text("type") == "broadcast"
                else -> true
            } && (query.isEmpty() || (chat.text("title") ?: "").contains(query, true) || (chat.optJSONObject("last")?.text("body") ?: "").contains(query, true))
        }
        if (shown.isEmpty()) {
            list.put(empty(if (chats.isEmpty()) "Belum ada chat. Tekan tombol hijau untuk mulai chat baru." else "Tidak ada chat yang cocok."), top = 24)
        }
        shown.forEach { chat -> list.put(chatRow(chat)) }
        list.put(View(app), height = 80)
    }

    private fun chatRow(chat: JSONObject): View {
        val last = chat.optJSONObject("last")
        val unread = chat.optInt("unread")
        return app.row {
            setPadding(0, app.dp(10), 0, app.dp(10))
            put(app.avatarOf(chat), 50, 50)
            fill(app.column {
                put(app.row {
                    fill(app.label(chat.text("title") ?: "", 16.5f, Weight.SEMIBOLD, R.color.wa_text).apply {
                        maxLines = 1
                        ellipsize = TextUtils.TruncateAt.END
                    })
                    put(app.label(last?.text("when") ?: "", 12f, if (unread > 0) Weight.SEMIBOLD else Weight.REGULAR, if (unread > 0) R.color.wa_badge else R.color.wa_muted), WRAP, start = 6)
                })
                put(app.row {
                    app.tick(last?.text("status"))?.let { put(it, 16, 11, bottom = 1) }
                    if (last?.text("kind") == "broadcast") {
                        put(app.icon(R.drawable.ic_megaphone, R.color.wa_muted), 14, 14, start = 2)
                    }
                    val text = when {
                        last == null -> if (chat.text("type") == "broadcast") "Belum ada pesan broadcast" else "Belum ada pesan"
                        last.text("sender") != null -> "${last.text("sender")}: ${last.text("body")}"
                        else -> last.text("body") ?: ""
                    }
                    fill(app.label(text, 14f, if (unread > 0) Weight.SEMIBOLD else Weight.REGULAR, if (unread > 0) R.color.wa_text else R.color.wa_muted).apply {
                        maxLines = 1
                        ellipsize = TextUtils.TruncateAt.END
                    }, start = 3)
                    if (unread > 0) {
                        put(app.label(if (unread > 99) "99+" else unread.toString(), 11.5f, Weight.BOLD, R.color.white).apply {
                            background = app.shape(R.color.wa_badge, radius = 11)
                            gravity = Gravity.CENTER
                            minWidth = app.dp(22)
                            setPadding(app.dp(6), 0, app.dp(6), 0)
                        }, WRAP, 22, start = 6)
                    }
                }, top = 3)
            }, start = 14)
            contentDescription = "${chat.text("title")}, ${if (unread > 0) "$unread belum dibaca" else ""}"
            onTap { app.show(ConversationScreen(app, chat.getInt("id"), chat.text("title") ?: "Chat")) }
            setOnLongClickListener {
                app.chatMenu(chat.getInt("id"), chat.text("type"), chat.text("title") ?: "Chat", null, { load() }, { load() })
                true
            }
        }
    }
}

/** One chat: wallpaper, bubbles with ticks, and the box to type in. */
class ConversationScreen(app: MainActivity, private val id: Int, title: String) : Screen(app, title) {
    private var chat: JSONObject? = null
    private var signature = ""
    private var first = true
    private val pending = mutableListOf<JSONObject>()
    private val ticker = Ticker(2500) { load() }

    private val about = app.label("", 12.5f, color = R.color.wa_muted).apply {
        maxLines = 1
        ellipsize = TextUtils.TruncateAt.END
    }
    private val strip = app.row {
        setBackgroundColor(app.getColor(R.color.wa_panel))
        pad(14, 8)
        put(app.label("Ketuk untuk info", 12.5f, Weight.SEMIBOLD, R.color.wa_green_dark), WRAP)
        fill(about, start = 10)
        put(app.iconButton(R.drawable.ic_dots, "Menu chat", R.color.wa_muted) { menu() }, 40, 40, start = 4)
        onTap { app.show(ChatInfoScreen(app, id)) }
    }
    private val messages = app.column { setPadding(app.dp(10), app.dp(8), app.dp(10), app.dp(10)) }
    private val scroll = ScrollView(app).apply {
        ChatWallpaper.into(app, this)
        isFillViewport = true
        addView(messages)
    }
    private val input = EditText(app).apply {
        background = app.shape(R.color.wa_in, radius = 22)
        hint = "Ketik pesan"
        textSize = 15.5f
        minHeight = app.dp(44)
        maxLines = 5
        inputType = InputType.TYPE_CLASS_TEXT or InputType.TYPE_TEXT_FLAG_MULTI_LINE or InputType.TYPE_TEXT_FLAG_CAP_SENTENCES
        setTextColor(app.getColor(R.color.wa_text))
        setHintTextColor(app.getColor(R.color.wa_muted))
        typeface = face(Weight.REGULAR)
        setPadding(app.dp(16), app.dp(10), app.dp(16), app.dp(10))
        contentDescription = "Pesan"
    }
    private val sendButton = FrameLayout(app).apply {
        background = circle(app.getColor(R.color.wa_green))
        addView(app.icon(R.drawable.ic_send, R.color.white), FrameLayout.LayoutParams(app.dp(22), app.dp(22), Gravity.CENTER))
        contentDescription = "Kirim"
        onTap { send() }
    }
    private val composer = app.row {
        gravity = Gravity.BOTTOM
        setBackgroundColor(app.getColor(R.color.wa_bg))
        setPadding(app.dp(8), app.dp(6), app.dp(8), app.dp(8))
        fill(input)
        put(sendButton, 46, 46, start = 6)
    }
    private val closed = app.label("Akun ini sudah tidak aktif. Pesan tidak bisa dikirim lagi.", 13.5f, color = R.color.wa_muted).apply {
        gravity = Gravity.CENTER
        setBackgroundColor(app.getColor(R.color.wa_panel))
        pad(16, 14)
        visibility = View.GONE
    }

    override val view: View = app.column {
        put(strip)
        put(scroll, height = 0, weight = 1f)
        put(composer)
        put(closed)
    }

    override val refreshable = false
    override val hidesNavigation = true

    override fun onShow() {
        Chats.open = id
        Notices.clearChat(app, id)
        load()
        ticker.start()
    }

    override fun onHide() {
        Chats.open = null
        ticker.stop()
        app.checkChat()
    }

    override fun load() {
        app.background({ app.api.get("/chat/conversations/$id").getJSONObject("data") }) { result ->
            result.onSuccess { apply(it) }.onFailure { failure ->
                if ((failure as? ApiException)?.status == 404) {
                    app.toast("Chat ini sudah tidak bisa dibuka.")
                    app.back()
                } else if (first) {
                    app.toast(failure.message ?: "")
                }
            }
        }
    }

    private fun apply(data: JSONObject) {
        chat = data
        about.text = data.text("about") ?: ""
        val inactive = data.text("type") == "direct" && data.text("about") in setOf("Sudah tidak aktif", "Akun terhapus")
        composer.visibility = if (inactive) View.GONE else View.VISIBLE
        closed.visibility = if (inactive) View.VISIBLE else View.GONE
        val list = data.objects("messages")
        val next = list.joinToString { "${it.optInt("id")}:${it.text("status")}" } + pending.size
        if (next != signature) {
            val incoming = signature.isNotEmpty() && list.lastOrNull()?.optBoolean("mine") == false
            signature = next
            draw(list)
            if (first || incoming) {
                markRead()
            }
        }
        first = false
    }

    private fun menu() = app.chatMenu(id, chat?.text("type"), title, { app.show(ChatInfoScreen(app, id)) }, {
        signature = ""
        load()
    }, { app.back() })

    private fun markRead() = app.background({ app.api.post("/chat/conversations/$id/read") }) {}

    private fun draw(list: List<JSONObject>) {
        val atBottom = !scroll.canScrollVertically(1)
        messages.removeAllViews()
        val group = chat?.text("type") == "group"
        if (chat?.optBoolean("has_more") != true && chat?.text("type") != "broadcast") {
            messages.put(chip("🔒 Pesan di chat ini hanya bisa dibaca oleh peserta chat.", R.color.wa_system), bottom = 4)
        }
        var day: String? = null
        var previous: String? = null
        (list + pending).forEach { message ->
            if (message.text("day") != day) {
                day = message.text("day")
                previous = null
                messages.put(chip((message.text("day_label") ?: "").uppercase(), R.color.wa_day), top = 8, bottom = 4)
            }
            if (message.text("kind") == "system") {
                previous = null
                messages.put(chip(message.text("body") ?: "", R.color.wa_system), top = 6, bottom = 4)
                return@forEach
            }
            val mine = message.optBoolean("mine")
            val sender = message.optJSONObject("sender")
            val who = if (mine) "me" else sender?.optInt("id")?.toString() ?: "gone"
            val starts = who != previous
            previous = who
            messages.put(bubble(message, mine, starts, group && !mine && starts, sender), top = if (starts) 8 else 2)
        }
        if (first || atBottom || pending.isNotEmpty()) {
            scroll.post { scroll.scrollTo(0, messages.height) }
        }
    }

    private fun chip(text: String, color: Int): View = FrameLayout(app).apply {
        addView(app.label(text, 12.5f, color = R.color.wa_muted).apply {
            gravity = Gravity.CENTER
            background = app.shape(color, radius = 8)
            setPadding(app.dp(12), app.dp(5), app.dp(12), app.dp(6))
            elevation = app.dp(1).toFloat()
        }, FrameLayout.LayoutParams(WRAP, WRAP, Gravity.CENTER_HORIZONTAL))
    }

    private fun bubble(message: JSONObject, mine: Boolean, starts: Boolean, showName: Boolean, sender: JSONObject?): View {
        val radius = app.dp(9).toFloat()
        val face = GradientDrawable().apply {
            setColor(app.getColor(if (mine) R.color.wa_out else R.color.wa_in))
            cornerRadii = when {
                !starts -> FloatArray(8) { radius }
                mine -> floatArrayOf(radius, radius, 0f, 0f, radius, radius, radius, radius)
                else -> floatArrayOf(0f, 0f, radius, radius, radius, radius, radius, radius)
            }
        }
        val card = app.column {
            background = face
            elevation = app.dp(1).toFloat()
            setPadding(app.dp(9), app.dp(6), app.dp(8), app.dp(5))
            if (showName) {
                put(TextView(app).apply {
                    text = sender?.text("name") ?: "Akun terhapus"
                    textSize = 13f
                    typeface = face(Weight.SEMIBOLD)
                    setTextColor(Chats.color(sender?.text("color")))
                }, WRAP, bottom = 2)
            }
            if (message.text("kind") == "broadcast") {
                put(app.row {
                    put(app.icon(R.drawable.ic_megaphone, R.color.wa_muted), 13, 13)
                    put(app.label("Broadcast", 12f, color = R.color.wa_muted), WRAP, start = 4)
                }, WRAP, bottom = 2)
            }
            put(app.label(message.text("body") ?: "", 15f, color = R.color.wa_text).apply { setTextIsSelectable(true) }, WRAP)
            put(app.row {
                gravity = Gravity.END or Gravity.CENTER_VERTICAL
                put(app.label(message.text("time") ?: "", 11f, color = R.color.wa_muted), WRAP)
                if (mine) {
                    app.tick(message.text("status"))?.let { put(it, 16, 11, start = 3) }
                }
            }, WRAP, top = 1)
        }
        (card.getChildAt(card.childCount - 1).layoutParams as LinearLayout.LayoutParams).gravity = Gravity.END
        return LinearLayout(app).apply {
            gravity = if (mine) Gravity.END else Gravity.START
            setPadding(if (mine) app.dp(48) else 0, 0, if (mine) 0 else app.dp(48), 0)
            addView(card, LinearLayout.LayoutParams(WRAP, WRAP))
        }
    }

    private fun send() {
        val body = input.text.toString().trim()
        if (body.isEmpty()) {
            return
        }
        input.setText("")
        val now = java.time.LocalTime.now()
        val temp = JSONObject().put("kind", "text").put("body", body).put("mine", true).put("status", "pending")
            .put("time", "%02d.%02d".format(now.hour, now.minute)).put("day", chat?.objects("messages")?.lastOrNull()?.text("day") ?: "")
        pending += temp
        signature = ""
        chat?.let { apply(it) }
        app.background({ app.api.post("/chat/conversations/$id/messages", mapOf("body" to body)) }) { result ->
            pending -= temp
            result.onFailure {
                app.toast(it.message ?: "")
                input.setText(body)
            }
            signature = ""
            load()
        }
    }
}

/** Start a chat: a colleague, a new group or a new broadcast list. */
class NewChatScreen(app: MainActivity) : Screen(app, "Chat baru") {
    private var people: List<JSONObject> = emptyList()
    private var query = ""
    private val list = app.column()

    override val refreshable = false
    override val hidesNavigation = true

    override val view: View by lazy { base().apply { setBackgroundColor(app.getColor(R.color.surface)) } }

    private fun base(): View = super.view

    override fun load() = fetch("/chat/contacts") { data ->
        people = data.objects("data")
        content.put(app.searchBox("Cari nama atau jabatan") {
            query = it
            drawList()
        }, height = 42, bottom = 6)
        content.put(list)
        drawList()
    }

    private fun drawList() {
        list.removeAllViews()
        if (query.isEmpty()) {
            list.put(action(R.drawable.ic_users, "Grup baru") { app.show(PickScreen(app, PickScreen.GROUP)) })
            if (Chats.canBroadcast) {
                list.put(action(R.drawable.ic_megaphone, "Broadcast baru") { app.show(PickScreen(app, PickScreen.BROADCAST)) })
            }
            list.put(app.label("Kontak di ${AppBranding.appName(app)}", 14f, Weight.SEMIBOLD, R.color.wa_green_dark), top = 14, bottom = 4)
        }
        val shown = people.filter { query.isEmpty() || (it.text("name") ?: "").contains(query, true) || (it.text("about") ?: "").contains(query, true) }
        if (shown.isEmpty()) {
            list.put(empty("Tidak ada kontak yang cocok."))
        }
        shown.forEach { person ->
            list.put(personRow(app, person) { start(person.getInt("id")) })
        }
    }

    private fun action(symbol: Int, name: String, open: () -> Unit): View = app.row {
        setPadding(0, app.dp(9), 0, app.dp(9))
        put(app.chatAvatar("", app.getColor(R.color.wa_green), 46, symbol), 46, 46)
        fill(app.label(name, 16f, Weight.SEMIBOLD, R.color.wa_text), start = 14)
        onTap(open)
    }

    private fun start(userId: Int) = app.background({ app.api.post("/chat/direct", mapOf("user_id" to userId)).getJSONObject("data").getInt("id") }) { result ->
        result.onSuccess { chatId ->
            val name = people.firstOrNull { it.getInt("id") == userId }?.text("name") ?: "Chat"
            app.back()
            app.show(ConversationScreen(app, chatId, name))
        }.onFailure { app.toast(it.message ?: "") }
    }
}

private fun personRow(app: MainActivity, person: JSONObject, chosen: Boolean? = null, tap: () -> Unit): View = app.row {
    setPadding(0, app.dp(9), 0, app.dp(9))
    put(app.chatAvatar(person.text("initials") ?: "?", Chats.color(person.text("color")), 46), 46, 46)
    fill(app.column {
        put(app.label(person.text("name") ?: "", 15.5f, Weight.SEMIBOLD, R.color.wa_text).apply {
            maxLines = 1
            ellipsize = TextUtils.TruncateAt.END
        })
        person.text("about")?.takeIf { it.isNotBlank() }?.let {
            put(app.label(it, 13f, color = R.color.wa_muted).apply {
                maxLines = 1
                ellipsize = TextUtils.TruncateAt.END
            }, top = 1)
        }
    }, start = 14)
    if (chosen != null) {
        put(FrameLayout(app).apply {
            background = if (chosen) circle(app.getColor(R.color.wa_green)) else app.shape(R.color.surface, R.color.wa_muted, 12)
            if (chosen) {
                addView(app.icon(R.drawable.ic_check, R.color.white), FrameLayout.LayoutParams(app.dp(16), app.dp(16), Gravity.CENTER))
            }
        }, 24, 24, start = 10)
        isSelected = chosen
    }
    onTap(tap)
}

/** Choose people for a new group or broadcast list, or to add to one. */
class PickScreen(app: MainActivity, private val mode: String, private val chatId: Int? = null, private val existing: Set<Int> = emptySet()) :
    Screen(app, when (mode) {
        GROUP -> "Grup baru"
        BROADCAST -> "Broadcast baru"
        else -> "Tambah anggota"
    }) {
    private var people: List<JSONObject> = emptyList()
    private val chosen = linkedSetOf<Int>()
    private var query = ""
    private val list = app.column()
    private val name = TextField(app, "name", if (mode == GROUP) "Nama grup" else "Nama daftar broadcast (opsional)")
    private val description = TextField(app, "description", "Deskripsi grup (opsional)", lines = 2)
    private lateinit var create: ActionButton

    override val refreshable = false
    override val hidesNavigation = true

    override val view: View by lazy { base().apply { setBackgroundColor(app.getColor(R.color.surface)) } }

    private fun base(): View = super.view

    override fun load() {
        if (people.isNotEmpty()) {
            return
        }
        fetch("/chat/contacts") { data ->
            people = data.objects("data").filter { it.getInt("id") !in existing }
            if (mode != ADD) {
                content.put(name, bottom = 10)
            }
            if (mode == GROUP) {
                content.put(description, bottom = 10)
            }
            create = app.button(when (mode) {
                GROUP -> "Buat grup"
                BROADCAST -> "Buat broadcast"
                else -> "Tambahkan"
            }, ButtonKind.PRIMARY, R.drawable.ic_check) { submit() }
            content.put(create, bottom = 12)
            content.put(app.searchBox("Cari nama atau jabatan") {
                query = it
                drawList()
            }, height = 42, bottom = 6)
            content.put(list)
            drawList()
        }
    }

    private fun drawList() {
        list.removeAllViews()
        create.rename(when (mode) {
            GROUP -> "Buat grup (${chosen.size} anggota)"
            BROADCAST -> "Buat broadcast (${chosen.size} penerima)"
            else -> "Tambahkan ${chosen.size} orang"
        }, R.drawable.ic_check)
        people.filter { query.isEmpty() || (it.text("name") ?: "").contains(query, true) || (it.text("about") ?: "").contains(query, true) }.forEach { person ->
            val personId = person.getInt("id")
            list.put(personRow(app, person, personId in chosen) {
                if (!chosen.remove(personId)) {
                    chosen += personId
                }
                drawList()
            })
        }
    }

    private fun submit() {
        if (chosen.isEmpty()) {
            app.toast("Pilih paling sedikit satu orang.")
            return
        }
        if (mode == GROUP && name.value == null) {
            name.error("Beri nama grup.")
            return
        }
        create.busy("Menyimpan…")
        val members = org.json.JSONArray(chosen.toList())
        app.background({
            when (mode) {
                GROUP -> app.api.post("/chat/groups", mapOf("name" to name.value, "description" to description.value, "members" to members)).getJSONObject("data").getInt("id")
                BROADCAST -> app.api.post("/chat/broadcasts", mapOf("name" to name.value, "members" to members)).getJSONObject("data").getInt("id")
                else -> {
                    app.api.post("/chat/conversations/$chatId/members", mapOf("members" to members))
                    chatId ?: 0
                }
            }
        }) { result ->
            create.busy(null)
            result.onSuccess { newId ->
                app.back()
                if (mode != ADD) {
                    app.back()
                    app.show(ConversationScreen(app, newId, name.value ?: if (mode == GROUP) "Grup" else "Broadcast"))
                }
            }.onFailure { app.toast(it.message ?: "") }
        }
    }

    companion object {
        const val GROUP = "group"
        const val BROADCAST = "broadcast"
        const val ADD = "add"
    }
}

/** Who is in the chat; admins add, remove and promote members, anyone may leave a group. */
class ChatInfoScreen(app: MainActivity, private val id: Int) : Screen(app, "Info chat") {
    override val hidesNavigation = true

    override fun load() = fetch("/chat/conversations/$id") { response ->
        val chat = response.getJSONObject("data")
        val type = chat.text("type")
        val admin = chat.optBoolean("is_admin") && type != "direct"
        content.put(app.column {
            gravity = Gravity.CENTER_HORIZONTAL
            put(app.avatarOf(chat, 110), 110, 110)
            put(app.label(chat.text("title") ?: "", 21f, Weight.BOLD).apply { gravity = Gravity.CENTER }, top = 12)
            put(app.label(when (type) {
                "group" -> "Grup · ${chat.objects("members").size} anggota"
                "broadcast" -> "${chat.objects("members").size} penerima"
                else -> chat.text("about") ?: ""
            }, 14f, color = R.color.muted).apply { gravity = Gravity.CENTER }, top = 2)
            if (admin) {
                put(app.button("Ubah nama", icon = R.drawable.ic_edit) { rename(chat) }, WRAP, top = 12)
            }
        }, top = 8, bottom = 14)
        if (type == "group") {
            content.put(app.panel {
                head("Deskripsi grup")
                put(app.label(chat.text("description") ?: "Belum ada deskripsi.", 14f).apply { pad(14, 10) })
            }, bottom = 12)
        }
        if (type == "broadcast") {
            content.put(app.notice("Pesan di daftar ini diterima tiap penerima di chat pribadinya dengan Anda. Balasan mereka masuk ke chat pribadi itu.", Tone.INFO), bottom = 12)
        }
        if (type != "direct") {
            val members = chat.objects("members")
            content.put(app.panel {
                head(if (type == "group") "${members.size} anggota" else "${members.size} penerima")
                if (admin) {
                    put(app.item(if (type == "group") "Tambah anggota" else "Tambah penerima", lead = sized(app.chatAvatar("", app.getColor(R.color.wa_green), 36, R.drawable.ic_plus))) {
                        app.show(PickScreen(app, PickScreen.ADD, id, members.map { it.getInt("id") }.toSet()))
                    })
                    line()
                }
                members.forEachIndexed { index, member ->
                    if (index > 0) {
                        line()
                    }
                    val me = member.optBoolean("is_me")
                    val lead = sized(app.chatAvatar(member.text("initials") ?: "?", Chats.color(member.text("color")), 36))
                    put(app.item(if (me) "Anda" else member.text("name") ?: "", member.text("about"), value = if (member.optBoolean("is_admin") && type == "group") "Admin" else null,
                        valueColor = R.color.wa_green_dark, lead = lead, action = if (admin && !me) ({ manage(chat, member) }) else null))
                }
            }, bottom = 12)
        }
        val title = chat.text("title") ?: "Chat"
        content.put(app.button("Bersihkan chat", ButtonKind.PLAIN, R.drawable.ic_trash) {
            app.clearChat(id, title) { app.toast("Chat dibersihkan.") }
        }, bottom = 10)
        content.put(app.button(chatRemoveLabel(type), ButtonKind.DANGER, if (type == "group") R.drawable.ic_exit else R.drawable.ic_trash) {
            app.removeChat(id, type, title) {
                app.back()
                app.back()
            }
        })
    }

    private fun rename(chat: JSONObject) {
        val field = EditText(app).apply {
            setText(chat.text("title"))
            setSelection(text.length)
            pad(20, 14)
        }
        AlertDialog.Builder(app).setTitle("Ubah nama").setView(field).setNegativeButton("Batal", null).setPositiveButton("Simpan") { _, _ ->
            app.background({ app.api.post("/chat/conversations/$id", mapOf("_method" to "PUT", "name" to field.text.toString().trim(), "description" to chat.text("description"))) }) { result ->
                result.onSuccess { restart() }.onFailure { app.toast(it.message ?: "") }
            }
        }.show()
    }

    private fun manage(chat: JSONObject, member: JSONObject) {
        val group = chat.text("type") == "group"
        val memberId = member.getInt("id")
        val options = buildList {
            if (group) {
                add((if (member.optBoolean("is_admin")) "Hapus sebagai admin" else "Jadikan admin") to { setAdmin(memberId, !member.optBoolean("is_admin")) })
                add("Kirim pesan" to { message(memberId, member.text("name") ?: "Chat") })
            }
            add((if (group) "Keluarkan dari grup" else "Hapus dari daftar") to {
                confirm("Keluarkan ${member.text("name")}?", "Dia tidak akan menerima pesan ${chat.text("title")} lagi.", "Keluarkan") { remove(memberId, false) }
            })
        }
        AlertDialog.Builder(app).setTitle(member.text("name")).setItems(options.map { it.first }.toTypedArray()) { _, which -> options[which].second() }.show()
    }

    private fun setAdmin(memberId: Int, admin: Boolean) = app.background({ app.api.post("/chat/conversations/$id/members/$memberId", mapOf("_method" to "PUT", "is_admin" to admin)) }) { result ->
        result.onSuccess { restart() }.onFailure { app.toast(it.message ?: "") }
    }

    private fun remove(memberId: Int, leaving: Boolean) = app.background({ app.api.post("/chat/conversations/$id/members/$memberId", mapOf("_method" to "DELETE")) }) { result ->
        result.onSuccess {
            if (leaving) {
                app.back()
                app.back()
            } else {
                restart()
            }
        }.onFailure { app.toast(it.message ?: "") }
    }

    private fun message(memberId: Int, name: String) = app.background({ app.api.post("/chat/direct", mapOf("user_id" to memberId)).getJSONObject("data").getInt("id") }) { result ->
        result.onSuccess { app.show(ConversationScreen(app, it, name)) }.onFailure { app.toast(it.message ?: "") }
    }
}

/** A message that just came in, shown above the navigation for a few seconds. */
fun MainActivity.chatBubble(message: JSONObject, open: () -> Unit): View = row {
    background = shape(R.color.surface, R.color.line_2, 14)
    elevation = dp(8).toFloat()
    setPadding(dp(12), dp(10), dp(12), dp(10))
    put(View(context).apply { background = shape(R.color.wa_badge, radius = 2) }, 4, 40)
    put(chatAvatar(message.text("initials") ?: "?", Chats.color(message.text("color")), 40), 40, 40, start = 10)
    fill(column {
        put(label(message.text("title") ?: "", 14f, Weight.BOLD).apply {
            maxLines = 1
            ellipsize = TextUtils.TruncateAt.END
        })
        put(label((if (message.text("type") == "group") "${message.text("sender")?.substringBefore(' ')}: " else "") + (message.text("body") ?: ""), 13.5f, color = R.color.muted).apply {
            maxLines = 2
            ellipsize = TextUtils.TruncateAt.END
        }, top = 1)
    }, start = 12)
    contentDescription = "Pesan baru dari ${message.text("title")}"
    onTap(open)
}

/** A 36 dp avatar that keeps its size where a row lays out its first view at its own size. */
private fun sized(avatar: View): View = FrameLayout(avatar.context).apply {
    addView(avatar, FrameLayout.LayoutParams(avatar.context.dp(36), avatar.context.dp(36)))
}

fun chatRemoveLabel(type: String?): String = when (type) {
    "group" -> "Keluar dari grup"
    "broadcast" -> "Hapus daftar broadcast"
    else -> "Hapus chat"
}

/** A chat's menu: its info, clearing it, and taking it off the list (delete, leave the group, delete the list). */
fun MainActivity.chatMenu(id: Int, type: String?, title: String, info: (() -> Unit)?, cleared: () -> Unit, removed: () -> Unit) {
    val options = buildList<Pair<String, () -> Unit>> {
        info?.let { add(Pair(when (type) { "group" -> "Info grup"; "broadcast" -> "Info daftar broadcast"; else -> "Info kontak" }, it)) }
        add(Pair("Bersihkan chat") { clearChat(id, title, cleared) })
        add(Pair(chatRemoveLabel(type)) { removeChat(id, type, title, removed) })
    }
    AlertDialog.Builder(this).setTitle(title).setItems(options.map { it.first }.toTypedArray()) { _, which -> options[which].second() }.show()
}

/** Empty the chat for this account. Messages every participant cleared are deleted from the server. */
fun MainActivity.clearChat(id: Int, title: String, done: () -> Unit) =
    askChat("Bersihkan chat?", "Semua pesan di chat $title hilang dari chat Anda. Pesan yang sudah dibersihkan semua peserta dihapus dari server.", "Bersihkan") {
        background({ api.post("/chat/conversations/$id/clear") }) { result ->
            result.onSuccess {
                Notices.clearChat(this, id)
                done()
            }.onFailure { toast(it.message ?: "") }
        }
    }

/** A direct chat leaves the list until a new message comes; a group is left; a broadcast list is deleted. */
fun MainActivity.removeChat(id: Int, type: String?, title: String, done: () -> Unit) {
    val (question, message, yes) = when (type) {
        "group" -> Triple("Keluar dari grup?", "Grup $title dan pesannya hilang dari daftar Anda, dan Anda tidak menerima pesan grup ini lagi.", "Keluar")
        "broadcast" -> Triple("Hapus daftar broadcast?", "Pesan yang sudah terkirim tetap ada di chat pribadi tiap penerima.", "Hapus")
        else -> Triple("Hapus chat?", "Semua pesan dengan $title hilang dari chat Anda. Chat muncul lagi bila ada pesan baru.", "Hapus chat")
    }
    askChat(question, message, yes) {
        background({ api.delete("/chat/conversations/$id") }) { result ->
            result.onSuccess {
                Notices.clearChat(this, id)
                done()
            }.onFailure { toast(it.message ?: "") }
        }
    }
}

private fun MainActivity.askChat(title: String, message: String, yes: String, action: () -> Unit) {
    AlertDialog.Builder(this).setTitle(title).setMessage(message).setNegativeButton("Batal", null).setPositiveButton(yes) { _, _ -> action() }.show()
}
