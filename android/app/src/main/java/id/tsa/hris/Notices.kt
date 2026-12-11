package id.tsa.hris

import android.Manifest
import android.app.Notification
import android.app.NotificationChannel
import android.app.NotificationManager
import android.app.PendingIntent
import android.app.job.JobInfo
import android.app.job.JobParameters
import android.app.job.JobScheduler
import android.app.job.JobService
import android.content.ComponentName
import android.content.Context
import android.content.Intent
import android.content.pm.PackageManager
import android.os.Build
import org.json.JSONObject
import java.util.concurrent.Executors

/**
 * Notifications without a push service: the app asks the server for new ones while it is open,
 * and the system wakes it about every 15 minutes when it is closed.
 */
object Notices {
    private const val CHANNEL = "updates"
    private const val JOB = 41
    private const val CHAT_CHANNEL = "chat"
    const val TARGET = "target"
    const val CHAT = "chat"
    const val CHAT_TITLE = "chat_title"

    /** Ask the system to check now and then, also after the phone restarts. A refusal never stops the app. */
    fun schedule(context: Context) = runCatching {
        val jobs = context.getSystemService(JobScheduler::class.java)
        if (jobs.getPendingJob(JOB) != null) {
            return@runCatching
        }
        jobs.schedule(JobInfo.Builder(JOB, ComponentName(context, NoticeJob::class.java))
            .setRequiredNetworkType(JobInfo.NETWORK_TYPE_ANY)
            .setPeriodic(15 * 60 * 1000L)
            .setPersisted(true)
            .build())
    }

    fun cancel(context: Context) = runCatching { context.getSystemService(JobScheduler::class.java).cancel(JOB) }

    /** Fetch the list and put the ones not seen before in the notification shade. Runs off the main thread. */
    fun check(context: Context, session: Session, api: Api): JSONObject? {
        if (session.token == null) {
            return null
        }
        val answer = api.get("/notifications")
        val items = answer.objects("data")
        val newest = items.firstOrNull()?.text("created_at")
        val seen = session.lastNotice
        if (seen != null) {
            items.filter { !it.optBoolean("read") && (it.text("created_at") ?: "") > seen }.take(5).reversed().forEach { show(context, it) }
        }
        if (newest != null && (seen == null || newest > seen)) {
            session.lastNotice = newest
        }
        return answer
    }

    private fun show(context: Context, notice: JSONObject) {
        if (Build.VERSION.SDK_INT >= 33 && context.checkSelfPermission(Manifest.permission.POST_NOTIFICATIONS) != PackageManager.PERMISSION_GRANTED) {
            return
        }
        val manager = context.getSystemService(NotificationManager::class.java)
        manager.createNotificationChannel(NotificationChannel(CHANNEL, "Persetujuan dan pengajuan", NotificationManager.IMPORTANCE_DEFAULT).apply {
            description = "Pengajuan yang menunggu Anda, keputusan atas pengajuan Anda, aset, dan gaji."
        })
        val open = Intent(context, MainActivity::class.java).apply {
            flags = Intent.FLAG_ACTIVITY_NEW_TASK or Intent.FLAG_ACTIVITY_CLEAR_TOP or Intent.FLAG_ACTIVITY_SINGLE_TOP
            putExtra(TARGET, notice.text("target"))
        }
        val id = (notice.text("id") ?: "").hashCode()
        val tap = PendingIntent.getActivity(context, id, open, PendingIntent.FLAG_UPDATE_CURRENT or PendingIntent.FLAG_IMMUTABLE)
        val title = notice.text("title") ?: ""
        val body = notice.text("body") ?: ""
        manager.notify(id, Notification.Builder(context, CHANNEL)
            .setSmallIcon(R.drawable.ic_bell)
            .setColor(context.getColor(R.color.fiber))
            .setContentTitle(title)
            .setContentText(body)
            .setStyle(Notification.BigTextStyle().bigText(body))
            .setContentIntent(tap)
            .setAutoCancel(true)
            .build())
    }

    /**
     * Ask the server for chat messages newer than the last one announced. The first check only remembers where it is,
     * so an old history never floods the shade. Runs off the main thread.
     */
    fun checkChat(session: Session, api: Api): JSONObject? {
        if (session.token == null) {
            return null
        }
        val seen = session.lastChat
        val answer = api.get("/chat/poll?since=$seen").getJSONObject("data")
        session.lastChat = maxOf(seen, answer.optInt("latest_id"))
        if (seen == 0) {
            answer.put("incoming", org.json.JSONArray())
        }
        return answer
    }

    /** New chat messages in the shade, one notification per chat, like a messaging app. */
    @Suppress("DEPRECATION")
    fun showChats(context: Context, incoming: List<JSONObject>) {
        if (incoming.isEmpty() || (Build.VERSION.SDK_INT >= 33 && context.checkSelfPermission(Manifest.permission.POST_NOTIFICATIONS) != PackageManager.PERMISSION_GRANTED)) {
            return
        }
        val manager = context.getSystemService(NotificationManager::class.java)
        manager.createNotificationChannel(NotificationChannel(CHAT_CHANNEL, "Chat", NotificationManager.IMPORTANCE_HIGH).apply {
            description = "Pesan baru dari rekan kerja, grup dan broadcast."
        })
        incoming.groupBy { it.optInt("conversation_id") }.forEach { (chatId, messages) ->
            val first = messages.first()
            val title = first.text("title") ?: "Chat"
            val group = first.text("type") == "group"
            val style = Notification.MessagingStyle("Anda").setConversationTitle(if (group) title else null)
            messages.forEach { style.addMessage(it.text("body") ?: "", System.currentTimeMillis(), if (group) it.text("sender") else title) }
            val open = Intent(context, MainActivity::class.java).apply {
                flags = Intent.FLAG_ACTIVITY_NEW_TASK or Intent.FLAG_ACTIVITY_CLEAR_TOP or Intent.FLAG_ACTIVITY_SINGLE_TOP
                putExtra(CHAT, chatId)
                putExtra(CHAT_TITLE, title)
            }
            val tap = PendingIntent.getActivity(context, 9000 + chatId, open, PendingIntent.FLAG_UPDATE_CURRENT or PendingIntent.FLAG_IMMUTABLE)
            manager.notify(9000 + chatId, Notification.Builder(context, CHAT_CHANNEL)
                .setSmallIcon(R.drawable.ic_chat)
                .setColor(context.getColor(R.color.wa_green))
                .setContentTitle(title)
                .setContentText(messages.last().text("body"))
                .setStyle(style)
                .setCategory(Notification.CATEGORY_MESSAGE)
                .setContentIntent(tap)
                .setAutoCancel(true)
                .build())
        }
    }

    /** Take a chat's notification away once it is open on screen. */
    fun clearChat(context: Context, chatId: Int) = runCatching { context.getSystemService(NotificationManager::class.java).cancel(9000 + chatId) }

    /** The tab a notification opens. */
    fun tab(target: String?): Tab? = when (target) {
        "approvals" -> Tab.APPROVALS
        "requests" -> Tab.REQUESTS
        "assets" -> Tab.ASSETS
        "inventory_requests" -> Tab.MATERIAL_REQUESTS
        "payslips" -> Tab.PAYSLIPS
        "attendance" -> Tab.ATTENDANCE
        "team" -> Tab.TEAM
        else -> null
    }
}

/** The periodic check the system runs while the app is closed. */
class NoticeJob : JobService() {
    private val worker = Executors.newSingleThreadExecutor()

    override fun onStartJob(params: JobParameters): Boolean {
        val session = Session(this)
        if (session.token == null) {
            Notices.cancel(this)
            return false
        }
        worker.execute {
            val api = Api(session)
            runCatching { Notices.check(this, session, api) }
            runCatching { Notices.checkChat(session, api)?.let { Notices.showChats(this, it.objects("incoming")) } }
            jobFinished(params, false)
        }
        return true
    }

    override fun onStopJob(params: JobParameters): Boolean = true

    override fun onDestroy() {
        worker.shutdown()
        super.onDestroy()
    }
}
