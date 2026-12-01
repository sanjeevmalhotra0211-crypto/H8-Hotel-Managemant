@file:OptIn(ExperimentalMaterial3Api::class)

package com.h8.hotel

import androidx.compose.foundation.horizontalScroll
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.Add
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp

@Composable
fun Fab(onClick: () -> Unit, modifier: Modifier) = FloatingActionButton(onClick, modifier.padding(16.dp), containerColor = Gold, contentColor = Navy) { Icon(Icons.Filled.Add, null) }

// ───────────────────────── Rooms ─────────────────────────
@Composable
fun RoomsScreen(initial: String, nav: (Screen) -> Unit) {
    val ctx = LocalContext.current; val scope = rememberCoroutineScope(); val admin = Session.role == "admin"
    val l = rememberLoader(Unit) { Api.call("rooms").getJSONArray("rooms").objs() }
    var filter by remember { mutableStateOf(initial) }
    var edit by remember { mutableStateOf<org.json.JSONObject?>(null) }
    var adding by remember { mutableStateOf(false) }
    var del by remember { mutableIntStateOf(0) }
    val statuses = listOf("available", "occupied", "reserved", "cleaning", "maintenance", "out_of_service")
    Box(Modifier.fillMaxSize()) {
        l.Content { all ->
            val list = all.filter { filter == "all" || it.s("status") == filter }
            Column(Modifier.fillMaxSize()) {
                Row(Modifier.horizontalScroll(rememberScrollState()).padding(12.dp, 8.dp), horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                    (listOf("all") + statuses).forEach { s -> FilterChip(filter == s, { filter = s }, { Text(if (s == "all") tr("all") else s.replace('_', ' ')) }) }
                }
                if (list.isEmpty()) Empty() else LazyColumn(contentPadding = PaddingValues(12.dp, 0.dp, 12.dp, 90.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                    items(list) { r ->
                        val st = r.s("status"); val col = when (st) { "available" -> Good; "occupied" -> Bad; else -> Warn }
                        H8Card(onClick = { if (r.i("guest_id") > 0) nav(Screen.Guest(r.i("guest_id"))) else if (admin) edit = r }) {
                            Row(verticalAlignment = Alignment.CenterVertically) {
                                Column(Modifier.weight(1f)) { Text("${tr("room")} ${r.s("room_number")}", fontWeight = FontWeight.Bold, fontSize = 17.sp); Text("${r.s("room_type")} • ${r.s("floor")} • ${money(r.d("price_per_night"))}", fontSize = 12.sp, color = Color.Gray) }
                                Tag(st.replace('_', ' '), col)
                            }
                            if (r.s("full_name").isNotBlank()) Text("${r.s("full_name")} • ${r.s("guest_mobile")}", fontSize = 13.sp, modifier = Modifier.padding(top = 6.dp))
                            if (admin) Row { TextButton({ edit = r }) { Text(tr("edit")) }; if (st == "available") TextButton({ del = r.i("id") }) { Text(tr("delete"), color = Bad) } }
                        }
                    }
                }
            }
        }
        if (admin) Fab({ adding = true }, Modifier.align(Alignment.BottomEnd))
    }
    val rf = listOf(F("room_number", tr("room_no"), required = true), F("floor", tr("floor")), F("room_type", tr("room_type")), F("price", tr("rate"), "number"), F("status", tr("status"), "select", statuses.map { it to it.replace('_', ' ') }), F("description", tr("description")))
    if (adding) FormDialog(tr("add"), rf, mapOf("room_type" to "Standard", "status" to "available"), { adding = false }) { v -> scope.act(ctx, tr("saved"), { adding = false; l.reload() }) { Api.call("room_save", v) } }
    edit?.let { r -> FormDialog(tr("edit"), rf, mapOf("room_number" to r.s("room_number"), "floor" to r.s("floor"), "room_type" to r.s("room_type"), "price" to r.d("price_per_night").toString(), "status" to r.s("status"), "description" to r.s("description")), { edit = null }) { v -> scope.act(ctx, tr("saved"), { edit = null; l.reload() }) { Api.call("room_save", v + ("id" to r.s("id"))) } } }
    if (del > 0) ConfirmDialog(tr("confirm_delete"), { del = 0 }) { scope.act(ctx, tr("saved"), { del = 0; l.reload() }) { Api.call("room_delete", mapOf("id" to del)) } }
}

// ───────────────────────── Payments / Bills ─────────────────────────
@Composable
fun PaymentsScreen(onlyToday: Boolean, nav: (Screen) -> Unit) {
    val l = rememberLoader(Unit) { Api.call("payments") }
    l.Content { j ->
        val all = j.getJSONArray("payments").objs(); val list = if (onlyToday) all.filter { it.s("payment_date") == today() } else all
        Column(Modifier.fillMaxSize()) {
            H8Card(Modifier.padding(12.dp)) { Kv(tr("payments") + if (onlyToday) " • " + tr("today") else "", money(list.sumOf { it.d("amount") }), Good) }
            ExportBar("payments", if (onlyToday) today() else "2000-01-01", today(), "Payments", listOf("Payment No", "Guest", "Date", "Amount", "Method", "Reference", "Received by")) {
                list.map { listOf(it.s("payment_no"), it.s("full_name"), it.s("payment_date"), money(it.d("amount")), it.s("method"), it.s("reference_no"), it.s("received_by_name")) }
            }
            if (list.isEmpty()) Empty() else LazyColumn(contentPadding = PaddingValues(12.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                items(list) { p -> H8Card(onClick = { nav(Screen.Guest(p.i("guest_id"))) }) {
                    Row { Column(Modifier.weight(1f)) { Text(p.s("full_name"), fontWeight = FontWeight.SemiBold); Text("${p.s("payment_date")} ${p.s("payment_time").take(5)} • ${p.s("method")} • ${p.s("payment_no")}", fontSize = 12.sp, color = Color.Gray) }
                        Text(money(p.d("amount")), fontWeight = FontWeight.Bold, color = Good) }
                } }
            }
        }
    }
}

@Composable
fun BillsScreen(nav: (Screen) -> Unit) {
    val l = rememberLoader(Unit) { Api.call("bills").getJSONArray("bills").objs() }
    l.Content { list ->
        Column(Modifier.fillMaxSize()) {
            Spacer(Modifier.height(10.dp))
            ExportBar("bills", "2000-01-01", today(), "Guest Bills", listOf("Bill No", "Guest", "Room", "Date", "Description", "Category", "Amount")) { list.map { listOf(it.s("bill_no"), it.s("full_name"), it.s("room_number"), it.s("bill_date"), it.s("description"), it.s("category"), money(it.d("amount"))) } }
            if (list.isEmpty()) Empty() else LazyColumn(contentPadding = PaddingValues(12.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                items(list) { b -> H8Card(onClick = { nav(Screen.Guest(b.i("guest_id"))) }) {
                    Row { Column(Modifier.weight(1f)) { Text("${b.s("full_name")} • ${tr("room")} ${b.s("room_number")}", fontWeight = FontWeight.SemiBold); Text("${b.s("description")} • ${b.s("category")} • ${b.s("bill_date")}", fontSize = 12.sp, color = Color.Gray) }
                        Text(money(b.d("amount")), fontWeight = FontWeight.Bold, color = Warn) }
                } }
            }
        }
    }
}

// ───────────────────────── Expenses ─────────────────────────
@Composable
fun ExpensesScreen(initial: String) {
    val ctx = LocalContext.current; val scope = rememberCoroutineScope(); val admin = Session.role == "admin"
    var range by remember { mutableStateOf(initial) }
    val from = when (range) { "today" -> today(); "month" -> monthStart(); else -> "2000-01-01" }
    val l = rememberLoader(range) { Api.call("expenses", mapOf("from" to from, "to" to today())) }
    var dlg by remember { mutableStateOf<org.json.JSONObject?>(null) }; var adding by remember { mutableStateOf(false) }; var del by remember { mutableIntStateOf(0) }
    val cats = listOf("Salary", "Electricity", "Water", "Food", "Maintenance", "Laundry", "Supplies", "Other").map { it to it }
    val ef = listOf(F("title", tr("title"), required = true), F("amount", tr("amount"), "number", required = true), F("category", tr("category"), "select", cats), F("payment_method", tr("method"), "select", methods), F("expense_date", tr("today"), "date"), F("reference_no", tr("reference")), F("note", tr("notes")))
    Box(Modifier.fillMaxSize()) {
        l.Content { j ->
            val list = j.getJSONArray("expenses").objs()
            Column(Modifier.fillMaxSize()) {
                Row(Modifier.padding(12.dp, 8.dp), horizontalArrangement = Arrangement.spacedBy(6.dp)) { listOf("today", "month", "all").forEach { r -> FilterChip(range == r, { range = r }, { Text(tr(r)) }) } }
                H8Card(Modifier.padding(horizontal = 12.dp)) { Kv(tr("expenses"), money(j.d("total")), Bad) }
                Spacer(Modifier.height(8.dp))
                ExportBar("expenses", from, today(), "Expenses", listOf("No", "Date", "Title", "Category", "Amount", "Method", "Added by")) { list.map { listOf(it.s("expense_no"), it.s("expense_date"), it.s("title"), it.s("category"), money(it.d("amount")), it.s("payment_method"), it.s("added_by_name")) } }
                if (list.isEmpty()) Empty() else LazyColumn(contentPadding = PaddingValues(12.dp, 8.dp, 12.dp, 90.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                    items(list) { e -> H8Card(onClick = { dlg = e }) {
                        Row { Column(Modifier.weight(1f)) { Text(e.s("title"), fontWeight = FontWeight.SemiBold); Text("${e.s("expense_date")} • ${e.s("category")} • ${e.s("payment_method")}", fontSize = 12.sp, color = Color.Gray) }
                            Text(money(e.d("amount")), fontWeight = FontWeight.Bold, color = Bad) }
                        if (admin) TextButton({ del = e.i("id") }) { Text(tr("delete"), color = Bad) }
                    } }
                }
            }
        }
        Fab({ adding = true }, Modifier.align(Alignment.BottomEnd))
    }
    if (adding) FormDialog(tr("add"), ef, mapOf("expense_date" to today(), "payment_method" to "Cash", "category" to "Other"), { adding = false }) { v -> scope.act(ctx, tr("saved"), { adding = false; l.reload() }) { Api.call("expense_save", v) } }
    dlg?.let { e -> FormDialog(tr("edit"), ef, mapOf("title" to e.s("title"), "amount" to e.d("amount").toString(), "category" to e.s("category"), "payment_method" to e.s("payment_method"), "expense_date" to e.s("expense_date"), "reference_no" to e.s("reference_no"), "note" to e.s("note")), { dlg = null }) { v -> scope.act(ctx, tr("saved"), { dlg = null; l.reload() }) { Api.call("expense_save", v + ("id" to e.s("id"))) } } }
    if (del > 0) ConfirmDialog(tr("confirm_delete"), { del = 0 }) { scope.act(ctx, tr("saved"), { del = 0; l.reload() }) { Api.call("expense_delete", mapOf("id" to del)) } }
}

// ───────────────────────── Agents (admin) ─────────────────────────
@Composable
fun AgentsScreen() {
    val ctx = LocalContext.current; val scope = rememberCoroutineScope()
    val l = rememberLoader(Unit) { Api.call("agents").getJSONArray("agents").objs() }
    var edit by remember { mutableStateOf<org.json.JSONObject?>(null) }; var adding by remember { mutableStateOf(false) }; var del by remember { mutableIntStateOf(0) }
    val af = listOf(F("name", tr("name"), required = true), F("username", tr("username"), required = true), F("mobile", tr("mobile")), F("email", tr("email")), F("password", tr("pw_keep"), "password"), F("status", tr("status"), "select", listOf("1" to tr("active"), "0" to tr("blocked"))))
    Box(Modifier.fillMaxSize()) {
        l.Content { list ->
            if (list.isEmpty()) Empty() else LazyColumn(contentPadding = PaddingValues(12.dp, 12.dp, 12.dp, 90.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                items(list) { a -> H8Card {
                    Row(verticalAlignment = Alignment.CenterVertically) { Column(Modifier.weight(1f)) { Text(a.s("name"), fontWeight = FontWeight.Bold); Text("${a.s("username")} • ${a.s("mobile")}", fontSize = 12.sp, color = Color.Gray); Text(a.s("last_login").ifBlank { "—" }, fontSize = 11.sp, color = Color.Gray) }
                        Tag(if (a.i("status") == 1) tr("active") else tr("blocked"), if (a.i("status") == 1) Good else Bad) }
                    Row { TextButton({ edit = a }) { Text(tr("edit")) }; TextButton({ del = a.i("id") }) { Text(tr("delete"), color = Bad) } }
                } }
            }
        }
        Fab({ adding = true }, Modifier.align(Alignment.BottomEnd))
    }
    if (adding) FormDialog(tr("agent_new"), af, mapOf("status" to "1"), { adding = false }) { v -> scope.act(ctx, tr("saved"), { adding = false; l.reload() }) { Api.call("agent_save", v) } }
    edit?.let { a -> FormDialog(tr("edit"), af, mapOf("name" to a.s("name"), "username" to a.s("username"), "mobile" to a.s("mobile"), "email" to a.s("email"), "status" to a.i("status").toString()), { edit = null }) { v -> scope.act(ctx, tr("saved"), { edit = null; l.reload() }) { Api.call("agent_save", v + ("id" to a.s("id"))) } } }
    if (del > 0) ConfirmDialog(tr("confirm_delete"), { del = 0 }) { scope.act(ctx, tr("saved"), { del = 0; l.reload() }) { Api.call("agent_delete", mapOf("id" to del)) } }
}

// ───────────────────────── Reports (admin) ─────────────────────────
@Composable
fun ReportsScreen(nav: (Screen) -> Unit) {
    var from by remember { mutableStateOf(monthStart()) }; var to by remember { mutableStateOf(today()) }
    val l = rememberLoader(from + to) { Api.call("reports", mapOf("from" to from, "to" to to)) }
    Column(Modifier.fillMaxSize()) {
        Row(Modifier.padding(12.dp), horizontalArrangement = Arrangement.spacedBy(8.dp)) { DateBox(tr("from"), from, Modifier.weight(1f)) { from = it }; DateBox(tr("to"), to, Modifier.weight(1f)) { to = it } }
        l.Content { j ->
            val s = j.getJSONObject("summary"); val gs = j.getJSONArray("guests").objs()
            Column(Modifier.fillMaxSize()) {
                ExportBar("report", from, to, "Report $from to $to", guestHeaders) { guestRows(gs) }
                LazyColumn(contentPadding = PaddingValues(12.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                    item { H8Card { Kv(tr("checkins"), s.i("checkins").toString()); Kv(tr("checkouts"), s.i("checkouts").toString()); Kv(tr("collection"), money(s.d("collection")), Good); Kv(tr("expenses"), money(s.d("expenses")), Bad); Kv(tr("net"), money(s.d("net")), if (s.d("net") >= 0) Good else Bad); Kv(tr("pending"), money(s.d("pending_now")), Bad) } }
                    items(gs) { g -> H8Card(onClick = { nav(Screen.Guest(g.i("id"))) }) { Text(g.s("full_name"), fontWeight = FontWeight.SemiBold); Text("${g.s("serial_no")} • ${tr("room")} ${g.s("room_number")} • ${g.s("checkin_date")}", fontSize = 12.sp, color = Color.Gray); Kv(tr("paid"), money(g.d("paid")), Good); Kv(tr("pending_short"), money(g.d("pending")), if (g.d("pending") > 0) Bad else Good) } }
                    if (gs.isEmpty()) item { Empty() }
                }
            }
        }
    }
}

@Composable
fun ActivityScreen() {
    val l = rememberLoader(Unit) { Api.call("activity").getJSONArray("logs").objs() }
    l.Content { list -> if (list.isEmpty()) Empty() else LazyColumn(contentPadding = PaddingValues(12.dp), verticalArrangement = Arrangement.spacedBy(6.dp)) {
        items(list) { x -> H8Card { Text("${x.s("action")} • ${x.s("who")}", fontWeight = FontWeight.SemiBold, fontSize = 14.sp); Text(x.s("details"), fontSize = 12.sp); Text("${x.s("created_at")} • ${x.s("ip_address")}", fontSize = 11.sp, color = Color.Gray) } } } }
}

// ───────────────────────── Settings (admin) & Account ─────────────────────────
@Composable
fun SettingsScreen() {
    val ctx = LocalContext.current; val scope = rememberCoroutineScope()
    val l = rememberLoader(Unit) { Api.call("settings").getJSONObject("settings") }
    l.Content { s ->
        val keys = listOf("hotel_name", "hotel_address", "hotel_phone", "hotel_email", "currency", "checkin_time", "checkout_time", "receipt_prefix")
        val labels = listOf(tr("hotel_name"), tr("hotel_address"), tr("hotel_phone"), tr("hotel_email"), "Currency", "Check-in time", "Check-out time", "Receipt prefix")
        val v = remember { mutableStateMapOf<String, String>().apply { keys.forEach { put(it, s.s(it)) } } }
        Column(Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(14.dp)) {
            FormFields(keys.mapIndexed { i, k -> F(k, labels[i]) }, v)
            Button({ scope.act(ctx, tr("saved")) { Api.call("settings_save", v.toMap()) } }, Modifier.fillMaxWidth().height(50.dp)) { Text(tr("save")) }
        }
    }
}

@Composable
fun AccountScreen() {
    val ctx = LocalContext.current; val scope = rememberCoroutineScope()
    var pw by remember { mutableStateOf(false) }; var server by remember { mutableStateOf(Session.server) }
    Column(Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(14.dp), verticalArrangement = Arrangement.spacedBy(12.dp)) {
        H8Card { Text(Session.userName, fontWeight = FontWeight.Bold, fontSize = 18.sp); Text(tr(Session.role), color = Color.Gray) }
        H8Card { Text(tr("language"), fontWeight = FontWeight.SemiBold); Spacer(Modifier.height(6.dp)); LangPicker() }
        H8Card {
            OutlinedTextField(server, { server = it }, Modifier.fillMaxWidth(), label = { Text(tr("server")) }, singleLine = true)
            TextButton({ Session.saveServer(server); toast(ctx, tr("saved")) }) { Text(tr("save")) }
        }
        OutlinedButton({ pw = true }, Modifier.fillMaxWidth()) { Text(tr("change_pw")) }
        Button({ scope.act(ctx) { try { Api.call("logout") } catch (_: Exception) {}; Session.clear(Session.role) } }, Modifier.fillMaxWidth(), colors = ButtonDefaults.buttonColors(containerColor = Bad)) { Text(tr("logout")) }
    }
    if (pw) FormDialog(tr("change_pw"), listOf(F("old_password", tr("old_pw"), "password", required = true), F("new_password", tr("new_pw"), "password", required = true)), emptyMap(), { pw = false }) { v -> scope.act(ctx, tr("saved"), { pw = false }) { Api.call("change_password", v) } }
}
