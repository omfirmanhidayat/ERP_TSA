package id.tsa.hris

import org.json.JSONArray
import org.json.JSONException
import org.json.JSONObject
import java.io.File
import java.io.IOException
import java.net.HttpURLConnection
import java.net.MalformedURLException
import java.net.URL
import java.util.UUID

/** A refusal or failure that can be shown to the user as it is. */
class ApiException(message: String, val status: Int = 0, val fields: Map<String, String> = emptyMap()) : Exception(message)

/** A file to send with a form. */
class Upload(val field: String, val name: String, val mime: String, val bytes: ByteArray)

/** Talks to the Laravel mobile API. Every call blocks, so use it through [MainActivity.background]. */
class Api(private val session: Session) {
    /** Headers sent with every call, such as the key that keeps payslips open for a few minutes. */
    val headers: MutableMap<String, String> = mutableMapOf()

    fun get(path: String): JSONObject = json(open("GET", path))

    fun delete(path: String): JSONObject = json(open("DELETE", path))

    fun post(path: String, values: Map<String, Any?> = emptyMap(), file: Upload? = null): JSONObject {
        val connection = open("POST", path)
        connection.doOutput = true
        if (file == null) {
            connection.setRequestProperty("Content-Type", "application/json")
            val body = JSONObject()
            values.forEach { (key, value) -> body.put(key, value ?: JSONObject.NULL) }
            send(connection, body.toString().toByteArray())
        } else {
            val boundary = "tsa-" + UUID.randomUUID()
            connection.setRequestProperty("Content-Type", "multipart/form-data; boundary=$boundary")
            send(connection, multipart(boundary, values, file))
        }
        return json(connection)
    }

    /** Save a file from the server into [directory] and return it with its type. */
    fun download(path: String, directory: File, name: String): Pair<File, String> {
        val connection = open("GET", path)
        return reach {
            if (connection.responseCode !in 200..299) {
                throw failure(connection)
            }
            val mime = connection.contentType?.substringBefore(';') ?: "application/octet-stream"
            val extension = when (mime) {
                "application/pdf" -> ".pdf"
                "image/png" -> ".png"
                "image/webp" -> ".webp"
                "application/vnd.android.package-archive" -> ".apk"
                else -> ".jpg"
            }
            directory.mkdirs()
            val file = File(directory, name + extension)
            connection.inputStream.use { input -> file.outputStream().use { input.copyTo(it) } }
            file to mime
        }
    }

    private fun open(method: String, path: String): HttpURLConnection {
        val url = try {
            URL(session.server + path)
        } catch (_: MalformedURLException) {
            throw ApiException("Alamat server tidak benar.")
        }
        return (url.openConnection() as HttpURLConnection).apply {
            requestMethod = method
            connectTimeout = 10_000
            readTimeout = 30_000
            instanceFollowRedirects = false
            setRequestProperty("Accept", "application/json")
            session.token?.let { setRequestProperty("Authorization", "Bearer $it") }
            headers.forEach { (name, value) -> setRequestProperty(name, value) }
        }
    }

    private fun send(connection: HttpURLConnection, body: ByteArray) = reach {
        connection.setFixedLengthStreamingMode(body.size)
        connection.outputStream.use { it.write(body) }
    }

    private fun json(connection: HttpURLConnection): JSONObject = reach {
        if (connection.responseCode !in 200..299) {
            throw failure(connection)
        }
        try {
            JSONObject(connection.inputStream.bufferedReader().use { it.readText() })
        } catch (_: JSONException) {
            throw ApiException("Jawaban server tidak bisa dibaca. Pastikan alamat servernya benar.")
        }
    }

    private fun failure(connection: HttpURLConnection): ApiException {
        val status = connection.responseCode
        val body = try {
            JSONObject(connection.errorStream?.bufferedReader()?.use { it.readText() } ?: "{}")
        } catch (_: JSONException) {
            JSONObject()
        }
        val fields = body.optJSONObject("errors")?.let { errors ->
            errors.keys().asSequence().associateWith { errors.getJSONArray(it).optString(0) }
        } ?: emptyMap()
        val message = when {
            fields.isNotEmpty() -> fields.values.first()
            status >= 500 -> "Server sedang bermasalah. Coba lagi beberapa saat."
            status == 429 -> "Terlalu banyak percobaan. Tunggu satu menit."
            status == 403 && body.text("message").isNullOrBlank() -> "Anda tidak punya akses untuk ini."
            else -> body.text("message")?.ifBlank { null } ?: "Permintaan ditolak server ($status)."
        }
        return ApiException(message, status, fields)
    }

    private fun <T> reach(action: () -> T): T = try {
        action()
    } catch (_: IOException) {
        throw ApiException("Server tidak bisa dihubungi. Periksa koneksi internet Anda.")
    }

    private fun multipart(boundary: String, values: Map<String, Any?>, file: Upload): ByteArray {
        val head = StringBuilder()
        values.filterValues { it != null }.forEach { (key, value) ->
            head.append("--$boundary\r\nContent-Disposition: form-data; name=\"$key\"\r\n\r\n$value\r\n")
        }
        val name = file.name.replace(Regex("[\"\\r\\n]"), "_")
        head.append("--$boundary\r\nContent-Disposition: form-data; name=\"${file.field}\"; filename=\"$name\"\r\nContent-Type: ${file.mime}\r\n\r\n")
        return head.toString().toByteArray() + file.bytes + "\r\n--$boundary--\r\n".toByteArray()
    }
}

/** A text value, or null when it is missing or JSON null. */
fun JSONObject.text(key: String): String? = if (isNull(key)) null else optString(key)

fun JSONObject.objects(key: String): List<JSONObject> = optJSONArray(key)?.objects() ?: emptyList()

fun JSONArray.objects(): List<JSONObject> = (0 until length()).map { getJSONObject(it) }
