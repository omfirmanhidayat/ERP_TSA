package id.tsa.hris

import android.content.Context
import android.content.res.Configuration
import org.json.JSONObject

/** Who is logged in, kept on this phone only. */
class Session(context: Context) {
    private val store = context.getSharedPreferences(STORE, Context.MODE_PRIVATE)

    val token: String?
        get() = store.getString("token", null)

    val profile: Profile?
        get() = store.getString("profile", null)?.let { Profile(JSONObject(it)) }

    var server: String
        get() = if (BuildConfig.DEBUG) store.getString("server", null) ?: BuildConfig.API_BASE_URL else BuildConfig.API_BASE_URL
        set(value) = store.edit().putString("server", value).apply()

    /** light, dark or system. */
    var theme: String
        get() = store.getString("theme", null) ?: "system"
        set(value) = store.edit().putString("theme", value).apply()

    /** Version of the last update the app offered, so each release is offered once. */
    var offeredUpdate: String?
        get() = store.getString("offered_update", null)
        set(value) = store.edit().putString("offered_update", value).apply()

    /** Time of the newest notification already shown on this phone. */
    var lastNotice: String?
        get() = store.getString("last_notice", null)
        set(value) = store.edit().putString("last_notice", value).apply()

    /** Id of the newest chat message already announced on this phone; 0 until the first check. */
    var lastChat: Int
        get() = store.getInt("last_chat", 0)
        set(value) = store.edit().putInt("last_chat", value).apply()

    fun open(token: String, profile: JSONObject) {
        store.edit().putString("token", token).putString("profile", profile.toString()).remove("last_notice").remove("last_chat").apply()
    }

    fun update(profile: JSONObject) {
        store.edit().putString("profile", profile.toString()).apply()
    }

    fun close() {
        store.edit().remove("token").remove("profile").remove("last_notice").remove("last_chat").apply()
    }

    companion object {
        const val STORE = "tsa-hris"

        /** The configuration with the light or dark choice made in the app. */
        fun themed(base: Context, configuration: Configuration): Configuration {
            val night = when (base.getSharedPreferences(STORE, Context.MODE_PRIVATE).getString("theme", null)) {
                "light" -> Configuration.UI_MODE_NIGHT_NO
                "dark" -> Configuration.UI_MODE_NIGHT_YES
                else -> return configuration
            }
            configuration.uiMode = (configuration.uiMode and Configuration.UI_MODE_NIGHT_MASK.inv()) or night
            return configuration
        }
    }
}

/** The logged-in account and what its role may open. */
class Profile(private val data: JSONObject) {
    val name: String = data.text("name") ?: ""
    val username: String = data.text("username") ?: ""
    val role: String = data.text("role") ?: ""
    val hasEmployee: Boolean = data.optBoolean("has_employee")
    val seesTeam: Boolean = data.optBoolean("sees_team")
    val seesEveryone: Boolean = data.optBoolean("sees_everyone")
    val seesAssets: Boolean = data.optBoolean("sees_assets")
    val seesAssetRegister: Boolean = data.optBoolean("sees_asset_register", seesAssets)
    val seesAssetRequests: Boolean = data.optBoolean("sees_asset_requests", seesAssets)
    val seesOwnAssets: Boolean = data.optBoolean("sees_own_assets", hasEmployee)
    val requestsOwnAssets: Boolean = data.optBoolean("requests_own_assets", hasEmployee)
    val managesAssets: Boolean = data.optBoolean("manages_assets")
    val assetRequests: Int = data.optInt("asset_requests_waiting")
    val seesInventoryRequests: Boolean = data.optBoolean("sees_inventory_requests")
    val createsInventoryRequests: Boolean = data.optBoolean("creates_inventory_requests")
    val approvesInventoryRequests: Boolean = data.optBoolean("approves_inventory_requests")
    val pendingInventoryApprovals: Int = data.optInt("pending_inventory_approvals")
    val canScanBarcode: Boolean = data.optBoolean("can_scan_barcode")
    val canApproveScan: Boolean = data.optBoolean("can_approve_scan")
    val pendingScanApprovals: Int = data.optInt("pending_scan_approvals")
    val unread: Int = data.optInt("unread_notifications")
    val approvesDirectly: Boolean = data.optBoolean("approves_directly")
    val waiting: Int = data.optInt("pending_approvals") + data.optInt("pending_corrections")
    val employee: JSONObject? = data.optJSONObject("employee")
    val hasPhoto: Boolean = employee?.optBoolean("has_photo") == true
    val photoStamp: String = employee?.text("photo_updated_at") ?: ""

    /** Modules, settings and reports beyond self-service, from the account's permissions. Empty for most employees. */
    val modules: List<JSONObject> = data.objects("modules")

    /** Floating dock holds Beranda, Scan (if scanner role/permitted), Menu and Akun only. */
    val tabs: List<Tab> = if (!hasEmployee && !seesTeam && (canScanBarcode || canApproveScan)) {
        listOf(Tab.SCANNER, Tab.MENU, Tab.ACCOUNT)
    } else {
        listOfNotNull(
            Tab.HOME.takeIf { hasEmployee || seesTeam },
            Tab.SCANNER.takeIf { canScanBarcode || canApproveScan },
            Tab.MENU,
            Tab.ACCOUNT,
        )
    }

    /** Places reached from Menu that the app draws itself, in the order they are listed there. */
    val shortcuts: List<Tab> = listOfNotNull(
        Tab.ATTENDANCE.takeIf { hasEmployee },
        Tab.REQUESTS.takeIf { hasEmployee },
        Tab.PAYSLIPS.takeIf { hasEmployee },
        Tab.TEAM.takeIf { seesTeam },
        Tab.APPROVALS.takeIf { approvesDirectly || seesTeam || waiting > 0 },
        Tab.ASSETS.takeIf { seesAssets },
        Tab.MATERIAL_REQUESTS.takeIf { seesInventoryRequests || createsInventoryRequests },
        Tab.SCANNER.takeIf { canScanBarcode || canApproveScan },
    )
}

enum class Tab(val label: String, val icon: Int) {
    HOME("Beranda", R.drawable.ic_home),
    SCANNER("Scan", R.drawable.ic_camera),
    ATTENDANCE("Kehadiran", R.drawable.ic_calendar),
    REQUESTS("Pengajuan", R.drawable.ic_edit),
    PAYSLIPS("Slip gaji", R.drawable.ic_receipt),
    TEAM("Tim", R.drawable.ic_users),
    APPROVALS("Persetujuan", R.drawable.ic_inbox),
    ASSETS("Aset", R.drawable.ic_box),
    MATERIAL_REQUESTS("Permintaan Barang", R.drawable.ic_box),
    MENU("Menu", R.drawable.ic_grid),
    ACCOUNT("Akun", R.drawable.ic_user),
}
