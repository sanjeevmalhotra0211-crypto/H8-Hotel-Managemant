@file:OptIn(ExperimentalMaterial3Api::class)

package com.h8.hotel

import androidx.compose.foundation.Image
import androidx.compose.foundation.background
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.Add
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp

sealed interface Screen {
    data object Dashboard : Screen
    data class Guests(val view: String) : Screen
    data class Guest(val id: Int) : Screen
    data class GuestForm(val id: Int?) : Screen
    data class Rooms(val filter: String) : Screen
    data class Payments(val today: Boolean) : Screen
    data object Bills : Screen
    data class Expenses(val range: String) : Screen
    data object Agents : Screen
    data object Reports : Screen
    data object Activity : Screen
    data object Settings : Screen
    data object Account : Screen
}

// ───────────────────────── Login (Admin / Agent switch) ─────────────────────────
@Composable
fun LoginScreen() {
    val ctx = LocalContext.current; val scope = rememberCoroutineScope()
    var role by remember { mutableStateOf(if (Session.hasSession("admin") && !Session.hasSession("agent")) "agent" else "admin") }
    var user by remember { mutableStateOf("") }; var pass by remember { mutableStateOf("") }
    var server by remember { mutableStateOf(Session.server) }
    var busy by remember { mutableStateOf(false) }
    Column(Modifier.fillMaxSize().background(Brush.verticalGradient(listOf(Navy, Color(0xFF254696)))).verticalScroll(rememberScrollState()).padding(24.dp),
        horizontalAlignment = Alignment.CenterHorizontally) {
        Spacer(Modifier.height(24.dp))
        Box(Modifier.size(96.dp).clip(RoundedCornerShape(24.dp)).background(Color(0xFF142A62))) { Image(painterResource(R.drawable.ic_launcher_foreground), null, Modifier.fillMaxSize().padding(2.dp)) }
        Spacer(Modifier.height(12.dp))
        Text(tr("app"), color = Color.White, fontSize = 24.sp, fontWeight = FontWeight.Bold)
        Spacer(Modifier.height(16.dp))
        Card(Modifier.fillMaxWidth(), shape = RoundedCornerShape(22.dp)) {
            Column(Modifier.padding(20.dp), verticalArrangement = Arrangement.spacedBy(10.dp)) {
                Text(tr("login_as"), fontWeight = FontWeight.SemiBold)
                Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                    listOf("admin", "agent").forEach { r -> FilterChip(role == r, { role = r }, { Text(tr(r)) }, Modifier.weight(1f)) }
                }
                if (Session.hasSession(role)) {
                    Button({ Session.activate(role) }, Modifier.fillMaxWidth()) { Text("${tr("login")}: ${tr(role)} (" + Session.nameOf(role) + ")") }
                    HorizontalDivider()
                }
                OutlinedTextField(server, { server = it }, Modifier.fillMaxWidth(), label = { Text(tr("server")) }, singleLine = true)
                OutlinedTextField(user, { user = it }, Modifier.fillMaxWidth(), label = { Text(tr("username")) }, singleLine = true)
                OutlinedTextField(pass, { pass = it }, Modifier.fillMaxWidth(), label = { Text(tr("password")) }, singleLine = true,
                    visualTransformation = androidx.compose.ui.text.input.PasswordVisualTransformation())
                Button({
                    if (user.isBlank() || pass.isBlank() || server.isBlank()) { toast(ctx, tr("required")); return@Button }
                    busy = true; Session.saveServer(server)
                    scope.act(ctx, done = {}) {
                        try {
                            val j = Api.call("login", mapOf("username" to user.trim(), "password" to pass, "role" to role), auth = false)
                            Session.save(role, j.getString("token"), j.getJSONObject("user").s("name"))
                        } finally { busy = false }
                    }
                }, Modifier.fillMaxWidth().height(50.dp), enabled = !busy) { if (busy) CircularProgressIndicator(Modifier.size(22.dp), color = Color.White, strokeWidth = 2.dp) else Text(tr("login")) }
                Text(tr("language"), fontSize = 12.sp, color = Color.Gray)
                LangPicker()
            }
        }
    }
}

// ───────────────────────── Dashboard ─────────────────────────
@Composable
fun DashboardScreen(nav: (Screen) -> Unit) {
    val l = rememberLoader(Session.role) { Api.call("dashboard") }
    l.Content { j ->
        val c = j.getJSONObject("counts")
        val trend = j.getJSONArray("trend").objs().map { it.s("d").takeLast(5) to it.d("s") }
        class Card(val key: String, val v: String, val tint: Color, val go: Screen)
        val cards = listOf(
            Card("total", c.i("total").toString(), Navy, Screen.Guests("total")),
            Card("current", c.i("current").toString(), Good, Screen.Guests("current")),
            Card("today_in", c.i("today_in").toString(), Color(0xFF2563EB), Screen.Guests("today_in")),
            Card("today_out", c.i("today_out").toString(), Warn, Screen.Guests("today_out")),
            Card("yesterday_in", c.i("yesterday_in").toString(), Color(0xFF7C3AED), Screen.Guests("yesterday_in")),
            Card("yesterday_out", c.i("yesterday_out").toString(), Color(0xFF64748B), Screen.Guests("yesterday_out")),
            Card("available", c.i("available").toString(), Good, Screen.Rooms("available")),
            Card("occupied", c.i("occupied").toString(), Bad, Screen.Rooms("occupied")),
            Card("pending", money(c.d("pending")), Color(0xFFE11D48), Screen.Guests("pending")),
            Card("today_collection", money(c.d("today_collection")), Color(0xFF0D9488), Screen.Payments(true)),
            Card("today_expense", money(c.d("today_expense")), Warn, Screen.Expenses("today")),
            Card("month_expense", money(c.d("month_expense")), Bad, Screen.Expenses("month")),
        )
        LazyColumn(Modifier.fillMaxSize(), contentPadding = PaddingValues(12.dp), verticalArrangement = Arrangement.spacedBy(10.dp)) {
            item {
                Column(Modifier.fillMaxWidth().clip(RoundedCornerShape(18.dp)).background(Navy).padding(18.dp)) {
                    Text(j.s("hotel"), color = Gold, fontWeight = FontWeight.Bold, fontSize = 20.sp)
                    Text("${Session.userName} • ${tr(Session.role)}", color = Color.White, fontSize = 13.sp)
                    Spacer(Modifier.height(10.dp))
                    Button({ nav(Screen.GuestForm(null)) }, colors = ButtonDefaults.buttonColors(containerColor = Gold, contentColor = Navy)) { Icon(Icons.Filled.Add, null); Text(tr("new_checkin")) }
                }
            }
            items(cards.chunked(2)) { row ->
                Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(10.dp)) {
                    row.forEach { cd -> StatCard(tr(cd.key), cd.v, cd.tint, Modifier.weight(1f)) { nav(cd.go) } }
                    if (row.size == 1) Spacer(Modifier.weight(1f))
                }
            }
            item {
                H8Card(onClick = { nav(Screen.Payments(false)) }) {
                    Text(tr("week_collection"), fontWeight = FontWeight.SemiBold)
                    Spacer(Modifier.height(8.dp))
                    if (trend.isEmpty()) Text(tr("none"), color = Color.Gray) else BarChart(trend)
                }
            }
        }
    }
}

// ───────────────────────── Guests list ─────────────────────────
fun guestRows(gs: List<org.json.JSONObject>) = gs.map { listOf(it.s("serial_no"), it.s("full_name"), it.s("mobile"), it.s("room_number"), it.s("checkin_date"), it.s("actual_checkout").ifBlank { it.s("expected_checkout") }, money(it.d("total")), money(it.d("paid")), money(it.d("pending")), it.s("status")) }
val guestHeaders = listOf("Serial", "Guest", "Mobile", "Room", "Check-in", "Check-out", "Total", "Paid", "Pending", "Status")

@Composable
fun GuestsScreen(view: String, nav: (Screen) -> Unit) {
    var q by remember { mutableStateOf("") }
    val l = rememberLoader(view) { Api.call("guests", mapOf("view" to view)).getJSONArray("guests").objs() }
    Box(Modifier.fillMaxSize()) {
        l.Content { all ->
            val list = all.filter { q.isBlank() || (it.s("full_name") + it.s("mobile") + it.s("serial_no") + it.s("room_number")).contains(q, true) }
            Column(Modifier.fillMaxSize()) {
                OutlinedTextField(q, { q = it }, Modifier.fillMaxWidth().padding(12.dp, 10.dp, 12.dp, 4.dp), placeholder = { Text(tr("search")) }, singleLine = true)
                ExportBar("guests", pdfTitle = "Guests - " + tr(view).ifBlank { view }, headers = guestHeaders, rows = { guestRows(list) })
                if (list.isEmpty()) Empty() else LazyColumn(contentPadding = PaddingValues(12.dp, 8.dp, 12.dp, 90.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                    items(list) { g ->
                        H8Card(onClick = { nav(Screen.Guest(g.i("id"))) }) {
                            Row(verticalAlignment = Alignment.CenterVertically) {
                                Column(Modifier.weight(1f)) {
                                    Text(g.s("full_name"), fontWeight = FontWeight.Bold, fontSize = 16.sp)
                                    Text("${g.s("mobile")} • ${g.s("serial_no")}", fontSize = 12.sp, color = Color.Gray)
                                }
                                Tag(if (g.s("status") == "checked_in") tr("checked_in") else tr("checked_out"), if (g.s("status") == "checked_in") Good else Color.Gray)
                            }
                            Spacer(Modifier.height(6.dp))
                            Kv(tr("room"), g.s("room_number").ifBlank { "—" })
                            Kv(tr("checkin_date"), g.s("checkin_date") + " " + g.s("checkin_time").take(5))
                            Kv(tr("pending_short"), money(g.d("pending")), if (g.d("pending") > 0) Bad else Good)
                        }
                    }
                }
            }
        }
        FloatingActionButton({ nav(Screen.GuestForm(null)) }, Modifier.align(Alignment.BottomEnd).padding(16.dp), containerColor = Gold, contentColor = Navy) { Icon(Icons.Filled.Add, null) }
    }
}
