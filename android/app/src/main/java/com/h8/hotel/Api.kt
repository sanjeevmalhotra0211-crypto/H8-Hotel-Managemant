package com.h8.hotel

import android.content.Context
import android.content.SharedPreferences
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.setValue
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.withContext
import org.json.JSONArray
import org.json.JSONObject
import java.io.File
import java.net.HttpURLConnection
import java.net.URL

class ApiException(message: String, val code: Int = 0) : Exception(message)

fun JSONArray.objs(): List<JSONObject> = (0 until length()).map { getJSONObject(it) }
fun JSONObject.s(k: String): String = if (isNull(k)) "" else optString(k, "")
fun JSONObject.d(k: String): Double = if (isNull(k)) 0.0 else optDouble(k, 0.0)
fun JSONObject.i(k: String): Int = if (isNull(k)) 0 else optInt(k, 0)
fun money(v: Double): String = "₹" + String.format(java.util.Locale.US, "%,.2f", v)

/** Stores the server address, the language and one login session per role so Admin <-> Agent can be switched quickly. */
object Session {
    private lateinit var p: SharedPreferences
    var role by mutableStateOf("")          // active role: "admin" | "agent" | "" (logged out)
    var userName by mutableStateOf("")
    var server by mutableStateOf("")
    var expired by mutableStateOf(false)

    fun init(c: Context) {
        p = c.getSharedPreferences("h8", Context.MODE_PRIVATE)
        server = p.getString("server", "") ?: ""
        Lang.code = p.getString("lang", "en") ?: "en"
        val r = p.getString("role", "") ?: ""
        if (r.isNotEmpty() && token(r) != null) activate(r)
    }
    fun token(r: String = role): String? = p.getString("token_$r", null)
    fun hasSession(r: String) = token(r) != null
    fun nameOf(r: String): String = p.getString("name_$r", "") ?: ""
    fun activate(r: String) { role = r; userName = p.getString("name_$r", "") ?: ""; p.edit().putString("role", r).apply(); expired = false }
    fun save(r: String, token: String, name: String) { p.edit().putString("token_$r", token).putString("name_$r", name).apply(); activate(r) }
    fun clear(r: String) {
        p.edit().remove("token_$r").remove("name_$r").apply()
        val other = if (r == "admin") "agent" else "admin"
        if (role == r) { if (hasSession(other)) activate(other) else { role = ""; userName = ""; p.edit().remove("role").apply() } }
    }
    fun saveServer(url: String) { var u = url.trim(); if (u.isNotEmpty() && !u.endsWith("/")) u += "/"; if (u.isNotEmpty() && !u.startsWith("http")) u = "https://$u"; server = u; p.edit().putString("server", u).apply() }
    fun saveLang(c: String) { Lang.code = c; p.edit().putString("lang", c).apply() }
}

object Api {
    private fun endpoint(route: String): URL {
        if (Session.server.isBlank()) throw ApiException("Website address missing.")
        return URL(Session.server + "api/index.php?r=" + route)
    }

    suspend fun call(route: String, params: Map<String, Any?> = emptyMap(), auth: Boolean = true, tokenOverride: String? = null): JSONObject = withContext(Dispatchers.IO) {
        val con = endpoint(route).openConnection() as HttpURLConnection
        try {
            con.requestMethod = "POST"; con.connectTimeout = 20000; con.readTimeout = 40000; con.doOutput = true
            con.setRequestProperty("Content-Type", "application/json; charset=utf-8")
            if (auth) (tokenOverride ?: Session.token())?.let { con.setRequestProperty("Authorization", "Bearer $it") }
            val body = JSONObject(); params.forEach { (k, v) -> if (v != null) body.put(k, v) }
            con.outputStream.use { it.write(body.toString().toByteArray()) }
            val code = con.responseCode
            val text = (if (code in 200..299) con.inputStream else con.errorStream)?.bufferedReader()?.use { it.readText() } ?: ""
            val json = try { JSONObject(text) } catch (e: Exception) { throw ApiException("Server did not return valid data (HTTP $code). Check the website address and that /api/index.php exists.", code) }
            if (code == 401 && auth) { Session.expired = true }
            if (!json.optBoolean("ok", false)) throw ApiException(json.optString("error", "Request failed"), code)
            json
        } catch (e: ApiException) { throw e
        } catch (e: java.io.IOException) { throw ApiException("No connection to server. Check internet and website address.")
        } finally { con.disconnect() }
    }

    /** Downloads a server-built .xlsx into the cache folder. */
    suspend fun downloadXlsx(ctx: Context, what: String, from: String, to: String): File = withContext(Dispatchers.IO) {
        val con = endpoint("export").openConnection() as HttpURLConnection
        try {
            con.requestMethod = "POST"; con.doOutput = true; con.connectTimeout = 20000; con.readTimeout = 60000
            con.setRequestProperty("Content-Type", "application/json")
            con.setRequestProperty("Authorization", "Bearer ${Session.token()}")
            con.outputStream.use { it.write(JSONObject(mapOf("what" to what, "from" to from, "to" to to)).toString().toByteArray()) }
            if (con.responseCode != 200) {
                val t = con.errorStream?.bufferedReader()?.use { it.readText() } ?: ""
                throw ApiException(try { JSONObject(t).optString("error", "Export failed") } catch (e: Exception) { "Export failed (HTTP ${con.responseCode})" })
            }
            val dir = File(ctx.cacheDir, "exports").apply { mkdirs() }
            val f = File(dir, "h8_${what}_${System.currentTimeMillis()}.xlsx")
            con.inputStream.use { i -> f.outputStream().use { o -> i.copyTo(o) } }
            f
        } finally { con.disconnect() }
    }
}
