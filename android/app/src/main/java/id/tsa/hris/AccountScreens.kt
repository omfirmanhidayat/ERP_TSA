package id.tsa.hris

import org.json.JSONObject

import android.app.AlertDialog
import android.content.Intent
import android.net.Uri
import android.os.Build
import android.text.InputType
import android.view.Gravity
import android.view.View
import android.view.inputmethod.EditorInfo
import android.widget.LinearLayout
import android.widget.ScrollView

class LoginScreen(app: MainActivity, private val message: String? = null) : Screen(app, AppBranding.companyName(app)) {
    override val title: String
        get() = AppBranding.companyName(app)

    private val brandLogo = app.logo()
    private val brandName = app.label(AppBranding.appName(app), 16f, Weight.BOLD)
    private val brandCompany = app.label(AppBranding.companyName(app), 12.5f, color = R.color.muted)
    private val username = TextField(app, "username", "Username", type = InputType.TYPE_CLASS_TEXT or InputType.TYPE_TEXT_VARIATION_VISIBLE_PASSWORD).apply {
        lead(R.drawable.ic_user)
        input.hint = "Nama pengguna"
        input.setAutofillHints(View.AUTOFILL_HINT_USERNAME)
        input.imeOptions = EditorInfo.IME_ACTION_NEXT
    }
    private val password = TextField(app, "password", "Password", type = InputType.TYPE_CLASS_TEXT or InputType.TYPE_TEXT_VARIATION_PASSWORD).apply {
        lead(R.drawable.ic_lock)
        revealable()
        input.hint = "Password"
        input.setAutofillHints(View.AUTOFILL_HINT_PASSWORD)
        input.imeOptions = EditorInfo.IME_ACTION_DONE
        input.setOnEditorActionListener { _, _, _ ->
            send()
            true
        }
    }
    private val problem = app.notice("", Tone.DANGER).apply { visibility = View.GONE }
    private val button = app.button("Masuk", ButtonKind.PRIMARY) { send() }
    private val server = app.label("", 12.5f, color = R.color.muted)

    override val refreshable = false

    override fun onBranding() {
        brandLogo.applyBrandLogo()
        brandName.text = AppBranding.appName(app)
        brandCompany.text = AppBranding.companyName(app)
    }

    override val view: View = ScrollView(app).apply {
        isFillViewport = true
        setBackgroundColor(app.getColor(R.color.surface))
        addView(Page(app, 28).apply {
            put(app.row {
                gravity = Gravity.CENTER_VERTICAL
                put(brandLogo, 64, 36)
                put(app.column {
                    put(brandName)
                    put(brandCompany)
                }, WRAP, start = 12)
            }, top = 24, bottom = 40)
            put(app.label("Selamat datang 👋", 26f, Weight.BOLD))
            put(app.label("Masuk dengan akun yang diberikan HR.", 14.5f, color = R.color.muted), top = 6, bottom = 26)
            message?.let { put(app.notice(it, Tone.WARNING), bottom = 16) }
            put(problem, bottom = 16)
            put(username, bottom = 18)
            put(password, bottom = 26)
            put(button.apply { minimumHeight = app.dp(52) })
            put(app.label("Absensi, pengajuan, persetujuan, slip gaji, dan aset dalam satu aplikasi.", 13f, color = R.color.muted).apply { gravity = Gravity.CENTER }, top = 18)
            if (BuildConfig.DEBUG) {
                demo(this)
            }
        })
    }

    private fun send() {
        problem.visibility = View.GONE
        val name = username.value
        val secret = password.input.text.toString()
        if (name == null || secret.isEmpty()) {
            fail("Isi username dan password.")
            return
        }
        button.busy("Memeriksa…")
        val device = "${Build.MANUFACTURER} ${Build.MODEL}".take(80)
        app.background({ app.api.post("/login", mapOf("username" to name, "password" to secret, "device_name" to device)) }) { result ->
            button.busy(null)
            result.onSuccess {
                app.session.open(it.getString("access_token"), it.getJSONObject("user"))
                app.enter()
            }.onFailure { fail(it.message ?: "") }
        }
    }

    private fun fail(text: String) {
        problem.text = text
        problem.visibility = View.VISIBLE
    }

    /** Demo accounts and the server address, in the test build only. */
    private fun demo(parent: LinearLayout) {
        parent.put(app.label("Akun demo", 13.5f, Weight.SEMIBOLD), top = 30)
        parent.put(app.label("Hanya ada di versi uji.", 12.5f, color = R.color.muted), bottom = 4)
        listOf("Karyawan" to "karyawan.demo", "Atasan" to "atasan.demo", "HR" to "hr.demo", "Finance" to "finance.demo", "Gudang" to "warehouse.demo", "CEO" to "ceo.demo", "CFO" to "cfo.demo", "CTO" to "cto.demo", "Super Admin" to "admin.demo").forEach { (role, name) ->
            parent.line()
            parent.put(app.row {
                minimumHeight = app.dp(48)
                fill(app.label(role, 13.5f, Weight.MEDIUM))
                put(app.label(name, 13.5f, color = R.color.muted), WRAP)
                onTap {
                    username.input.setText(name)
                    password.input.setText(BuildConfig.DEMO_PASSWORD)
                }
            })
        }
        parent.line()
        parent.put(app.row {
            minimumHeight = app.dp(56)
            fill(server)
            put(app.label("Ubah", 13.5f, Weight.SEMIBOLD, R.color.fiber), WRAP, start = 12)
            onTap { changeServer() }
        })
        server.text = "Server: ${app.session.server}"
    }

    private fun changeServer() {
        val field = TextField(app, "server", "Alamat API", "Contoh: http://192.168.1.10:8000/api/mobile", type = InputType.TYPE_CLASS_TEXT or InputType.TYPE_TEXT_VARIATION_URI)
        field.input.setText(app.session.server)
        field.pad(22, 12)
        AlertDialog.Builder(app).setTitle("Server uji").setView(field).setNegativeButton("Batal", null).setPositiveButton("Simpan") { _, _ ->
            field.value?.let {
                app.session.server = it.trimEnd('/')
                server.text = "Server: ${app.session.server}"
                AppBranding.sync(app, force = true) { onBranding() }
            }
        }.show()
    }
}

class AccountScreen(app: MainActivity) : Screen(app, "Akun") {
    private var photoButton: ActionButton? = null

    override fun onShow() = app.session.profile?.let { draw(it) } ?: Unit

    override fun onProfile(profile: Profile) = draw(profile)

    private fun draw(profile: Profile) = redraw {
        val initials = profile.name.trim().split(Regex("\\s+")).filter { it.isNotEmpty() }.take(2).joinToString("") { it.take(1).uppercase() }.ifEmpty { "U" }
        val avatar = AvatarView(app, initials, 72)
        AvatarLoader.loadSelf(app, profile, avatar)

        content.put(app.panel {
            put(app.row {
                pad(16, 16)
                put(avatar, 72, 72)
                fill(app.column {
                    put(app.label(profile.name, 19f, Weight.BOLD))
                    put(app.label(profile.role, 13.5f, color = R.color.muted), top = 2)
                    profile.employee?.text("number")?.takeIf { it.isNotBlank() }?.let { nip ->
                        put(app.label("NIP $nip", 12.5f, Weight.MEDIUM, R.color.fiber_dark), top = 3)
                    }
                }, start = 14)
            })
            if (profile.hasEmployee) {
                line()
                val btn = app.button(if (profile.hasPhoto) "Ganti foto profil" else "Unggah foto profil", icon = R.drawable.ic_camera) {
                    choosePhotoSource()
                }
                photoButton = btn
                put(app.column {
                    pad(16, 12)
                    put(btn)
                })
                avatar.onTap { choosePhotoSource() }
            }
        })

        profile.employee?.let { employee ->
            section("Data kerja", listOf(
                "NIP" to employee.text("number"), "Jabatan" to employee.text("job_title"), "Unit" to employee.text("unit"),
                "Atasan" to employee.text("manager"), "Status kerja" to employee.text("type"), "Mulai bekerja" to employee.text("joined"),
                "Kontrak sampai" to employee.text("contract_ends"), "Jadwal" to employee.text("shift"),
            ))
            section("Kontak dan gaji", listOf(
                "Nama panggilan" to employee.text("preferred_name"), "NIK" to employee.text("identity_number"), "Telepon" to employee.text("phone"), "Email" to employee.text("email"),
                "Alamat" to employee.text("address"),
                "Rekening gaji" to employee.text("bank"), "Status PTKP" to employee.text("tax_status"),
            ))
            content.put(app.button("Ubah kontak, NIK & data pribadi", ButtonKind.PRIMARY) { app.show(PersonalProfileScreen(app, employee)) }, top = 12)
        }
        section("Akun", listOf("Username" to profile.username, "Versi aplikasi" to BuildConfig.VERSION_NAME, "Server" to app.session.server.takeIf { BuildConfig.DEBUG }))
        content.put(app.panel {
            put(app.item("Ganti password", "Berlaku juga untuk web", lead = app.icon(R.drawable.ic_key, R.color.muted)) { app.show(PasswordScreen(app)) })
            line()
            put(app.item("Notifikasi", if (profile.unread > 0) "${profile.unread} belum dibaca" else "Persetujuan, keputusan, aset, gaji", lead = app.icon(R.drawable.ic_bell, R.color.muted)) { app.show(NotificationsScreen(app)) })
            if (profile.seesOwnAssets && Tab.ASSETS !in profile.tabs) {
                line()
                put(app.item("Aset saya", "Barang yang Anda pegang, minta barang baru", lead = app.icon(R.drawable.ic_box, R.color.muted)) { app.show(MyAssetsScreen(app)) })
            }
        }, top = 16)
        content.put(app.panel {
            head("Tampilan")
            put(app.tabs(listOf("Terang", "Gelap", "Ikuti ponsel"), listOf("light", "dark", "system").indexOf(app.session.theme).coerceAtLeast(0)) {
                app.applyTheme(listOf("light", "dark", "system")[it])
            })
        }, top = 16)
        content.put(app.button("Keluar", ButtonKind.DANGER, R.drawable.ic_door) {
            confirm("Keluar dari aplikasi?", "Anda perlu memasukkan username dan password lagi untuk absen.", "Keluar") { signOut() }
        }, top = 16, bottom = 28)
    }

    private fun choosePhotoSource() {
        AlertDialog.Builder(app)
            .setTitle("Foto profil")
            .setItems(arrayOf("Ambil foto (Kamera)", "Pilih dari galeri")) { _, which ->
                val handler: (Result<Upload>) -> Unit = { picked ->
                    picked.onSuccess { uploadPhoto(it) }.onFailure { app.toast(it.message ?: "Foto gagal diambil.") }
                }
                if (which == 0) {
                    app.files.photograph(selfie = true, done = handler)
                } else {
                    app.files.pickImage(handler)
                }
            }
            .setNegativeButton("Batal", null)
            .show()
    }

    private fun uploadPhoto(upload: Upload) {
        photoButton?.busy("Mengunggah…")
        app.background({ app.api.post("/profile/photo", file = upload) }) { result ->
            photoButton?.busy(null)
            result.onSuccess { res ->
                AvatarLoader.clearSelf(app)
                res.optJSONObject("data")?.let { next ->
                    app.session.update(next)
                    draw(Profile(next))
                } ?: app.refreshProfile()
                app.toast(res.text("message") ?: "Foto profil diperbarui.")
            }.onFailure {
                app.toast(it.message ?: "Gagal memperbarui foto profil.")
            }
        }
    }

    private fun section(title: String, facts: List<Pair<String, String?>>) {
        val known = facts.filter { !it.second.isNullOrBlank() }
        content.put(app.panel {
            head(title)
            pad(1, 5)
            known.forEach { (name, value) -> put(app.fact(name, value!!)) }
        }, top = 16)
    }

    /** The phone forgets the account even when the server cannot be told. */
    private fun signOut() = app.background({ runCatching { app.api.post("/logout") } }) { app.leave() }
}

class PersonalProfileScreen(app: MainActivity, private val employee: JSONObject) : FormScreen(app, "Ubah data pribadi", "Simpan data") {
    override fun build() {
        fun text(key: String, name: String, type: Int = InputType.TYPE_CLASS_TEXT, lines: Int = 1) =
            TextField(app, key, name, type = type, lines = lines).apply { input.setText(employee.text(key).orEmpty()) }

        fields += listOf(
            text("preferred_name", "Nama panggilan"),
            text("identity_number", "NIK (16 digit KTP)", InputType.TYPE_CLASS_NUMBER),
            text("phone", "Nomor HP / WhatsApp", InputType.TYPE_CLASS_PHONE),
            text("email", "Email pribadi", InputType.TYPE_CLASS_TEXT or InputType.TYPE_TEXT_VARIATION_EMAIL_ADDRESS),
            text("address", "Alamat", lines = 3),
            ChoiceField(app, "gender", "Jenis kelamin", listOf("" to "Belum diisi", "male" to "Laki-laki", "female" to "Perempuan"), employee.text("gender")),
        )
        ready(app.notice("Perubahan tanggal lahir dan rekening gaji ditangani oleh HR.", Tone.INFO))
    }

    override fun submit(): String = app.api.post("/profile", fields.associate { it.key to it.value }).text("message") ?: "Data pribadi disimpan."

    override fun finished() {
        super.finished()
        app.refreshProfile()
    }
}

/** Change the password from the phone. Other phones signed in to this account are signed out. */
class PasswordScreen(app: MainActivity) : FormScreen(app, "Ganti password", "Simpan password") {
    private fun secret(key: String, title: String, hint: String? = null) = TextField(app, key, title, hint, type = InputType.TYPE_CLASS_TEXT or InputType.TYPE_TEXT_VARIATION_PASSWORD).apply {
        lead(R.drawable.ic_lock)
        revealable()
    }

    private val current = secret("current_password", "Password saat ini")
    private val fresh = secret("password", "Password baru", "Minimal 6 karakter, berisi huruf dan angka.")
    private val again = secret("password_confirmation", "Ulangi password baru")

    override fun build() {
        fields += listOf(current, fresh, again)
        ready(app.notice("Password ini juga dipakai untuk masuk ke web. Ponsel lain yang memakai akun ini akan keluar.", Tone.INFO))
    }

    override fun missing(): Pair<Field, String>? {
        val next = fresh.input.text.toString()
        return when {
            current.input.text.isEmpty() -> current to "Isi password saat ini."
            next.length < 6 || next.none { it.isLetter() } || next.none { it.isDigit() } -> fresh to "Minimal 6 karakter, berisi huruf dan angka."
            next != again.input.text.toString() -> again to "Belum sama dengan password baru."
            else -> null
        }
    }

    override fun submit(): String = app.api.post("/password", mapOf(
        "current_password" to current.input.text.toString(), "password" to fresh.input.text.toString(), "password_confirmation" to again.input.text.toString(),
    )).text("message") ?: "Password diganti."
}

/**
 * The same list as the bell on the web, one glass card per notification. Opening it marks everything read. A card
 * is swiped left or right to delete it, and "Hapus semua" clears the whole list after asking.
 */
class NotificationsScreen(app: MainActivity) : Screen(app, "Notifikasi") {
    private var left = 0

    override fun load() = fetch("/notifications") { data ->
        val items = data.objects("data")
        left = items.size
        if (items.isEmpty()) {
            content.put(app.panel { put(empty("Belum ada notifikasi.")) })
        } else {
            content.put(app.row {
                setPadding(app.dp(2), 0, 0, 0)
                fill(app.label("Geser ke kanan atau kiri untuk menghapus satu notifikasi.", 12.5f, color = R.color.muted))
                put(app.button("Hapus semua", icon = R.drawable.ic_trash) { clearAll() }, WRAP, start = 10)
            })
        }
        items.forEach { notice ->
            content.put(SwipeToDismiss(app, card(notice), CARD) { delete(notice) }, top = 10)
        }
        if (data.optInt("unread") > 0) {
            app.background({ app.api.post("/notifications/read") }) {
                app.markAllRead()
                app.refreshProfile()
            }
        }
    }

    private fun card(notice: JSONObject): View {
        val dot = View(app).apply { background = app.shape(if (notice.optBoolean("read")) R.color.line else R.color.fiber, radius = 5) }
        val open: (() -> Unit)? = if (notice.text("target") == AppUpdate.TARGET) {
            { AppUpdate.install(app) }
        } else {
            Notices.tab(notice.text("target"))?.let { next -> { app.visit(next) { app.screenFor(next) } } }
        }
        return app.item(notice.text("title") ?: "", listOfNotNull(notice.text("body"), notice.text("when")).joinToString("\n"), lead = android.widget.FrameLayout(app).apply {
            addView(dot, android.widget.FrameLayout.LayoutParams(app.dp(9), app.dp(9), Gravity.CENTER))
            minimumWidth = app.dp(12)
        }, action = open).apply {
            pad(16, 12)
            background = if (open == null) app.glass(CARD) else app.pressable(app.glass(CARD), app.shape(R.color.white, radius = CARD))
        }
    }

    /** The card has already slid away; tell the server, and bring it back with the reason if that fails. */
    private fun delete(notice: JSONObject) {
        left -= 1
        app.background({ app.api.delete("/notifications/${notice.getString("id")}") }) { result ->
            result.onSuccess {
                app.refreshProfile()
                if (left <= 0) {
                    load()
                }
            }.onFailure {
                app.toast(it.message ?: "Notifikasi gagal dihapus.")
                load()
            }
        }
    }

    private fun clearAll() {
        confirm("Hapus semua notifikasi?", "Semua $left notifikasi akan dihapus dan tidak bisa dikembalikan.", "Hapus semua") {
            app.background({ app.api.delete("/notifications") }) { result ->
                app.toast(result.fold({ it.text("message") ?: "Semua notifikasi dihapus." }, { it.message ?: "" }))
                app.refreshProfile()
                load()
            }
        }
    }
}

/** Open a WhatsApp chat with a colleague, with [message] typed in. Numbers starting with 0 get the Indonesian 62. */
fun MainActivity.whatsapp(number: String, message: String) {
    val digits = number.filter { it.isDigit() }.let { if (it.startsWith("0")) "62" + it.drop(1) else it }
    runCatching { startActivity(Intent(Intent.ACTION_VIEW, Uri.parse("https://wa.me/$digits?text=" + Uri.encode(message)))) }.onFailure { toast("WhatsApp tidak bisa dibuka. Nomor: $number") }
}

/** Open the dialler with a colleague's number. */
fun MainActivity.dial(number: String) {
    runCatching { startActivity(Intent(Intent.ACTION_DIAL, Uri.fromParts("tel", number, null))) }.onFailure { toast(number) }
}
