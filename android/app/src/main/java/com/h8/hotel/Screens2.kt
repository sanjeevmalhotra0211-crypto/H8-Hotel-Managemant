@file:OptIn(ExperimentalMaterial3Api::class)

package com.h8.hotel

import androidx.compose.foundation.layout.*
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.verticalScroll
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import kotlinx.coroutines.delay
import org.json.JSONObject

val methods = listOf("Cash", "UPI", "Card", "Bank Transfer", "Other").map { it to it }

// ───────────────────────── Guest detail ─────────────────────────
@Composable
fun GuestScreen(id: Int, nav: (Screen) -> Unit, back: () -> Unit) {
    val ctx = LocalContext.current; val scope = rememberCoroutineScope()
    val l = rememberLoader(id) { Api.call("guest", mapOf("id" to id)) }
    var dlg by remember { mutableStateOf("") }
    var target by remember { mutableIntStateOf(0) }
    l.Content { j ->
        val g = j.getJSONObject("guest"); val active = g.s("status") == "checked_in"; val admin = Session.role == "admin"
        val done = { dlg = ""; l.reload() }
        val payments = j.getJSONArray("payments").objs(); val bills = j.getJSONArray("bills").objs()
        val transfers = j.getJSONArray("transfers").objs(); val exts = j.getJSONArray("extensions").objs(); val logs = j.getJSONArray("logs").objs()

        LazyColumn(Modifier.fillMaxSize(), contentPadding = PaddingValues(12.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
            item {
                H8Card {
                    Row(verticalAlignment = Alignment.CenterVertically) {
                        Column(Modifier.weight(1f)) {
                            Text(g.s("full_name"), fontWeight = FontWeight.Bold, fontSize = 20.sp, color = Navy)
                            Text(g.s("serial_no"), fontSize = 12.sp, color = Color.Gray)
                        }
                        Tag(if (active) tr("checked_in") else tr("checked_out"), if (active) Good else Color.Gray)
                    }
                    Spacer(Modifier.height(8.dp))
                    Kv(tr("mobile"), g.s("mobile")); Kv(tr("email"), g.s("email").ifBlank { "—" })
                    Kv(tr("address"), listOf(g.s("address"), g.s("city"), g.s("state")).filter { it.isNotBlank() }.joinToString(", ").ifBlank { "—" })
                    Kv(g.s("id_type").ifBlank { "ID" }, g.s("id_number").ifBlank { "—" })
                    Kv(tr("room"), g.s("room_number").ifBlank { "—" }); Kv(tr("checkin_date"), g.s("checkin_date") + " " + g.s("checkin_time").take(5))
                    Kv(tr("expected_out"), g.s("expected_checkout").ifBlank { "—" })
                    if (!active) Kv(tr("checkout"), g.s("actual_checkout"))
                    Kv(tr("booking_site"), if (g.s("booking_source_type") == "online") g.s("booking_site").ifBlank { tr("online") } else tr("direct"))
                    Kv(tr("agent_by"), g.s("agent").ifBlank { "—" })
                }
            }
            item {
                H8Card {
                    Kv(tr("rate"), money(g.d("rate"))); Kv(tr("nights"), g.i("nights").toString())
                    Kv(tr("extra_bills"), money(g.d("extra_bills"))); Kv(tr("total_bill"), money(g.d("total")))
                    Kv(tr("paid"), money(g.d("paid")), Good); Kv(tr("pending_short"), money(g.d("pending")), if (g.d("pending") > 0) Bad else Good)
                }
            }
            item {
                Column(verticalArrangement = Arrangement.spacedBy(6.dp)) {
                    Row(horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                        OutlinedButton({ nav(Screen.GuestForm(id)) }, Modifier.weight(1f)) { Text(tr("edit")) }
                        if (active) Button({ dlg = "pay" }, Modifier.weight(1f)) { Text(tr("add_payment")) }
                    }
                    if (active) {
                        Row(horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                            OutlinedButton({ dlg = "bill" }, Modifier.weight(1f)) { Text(tr("add_bill")) }
                            OutlinedButton({ dlg = "extend" }, Modifier.weight(1f)) { Text(tr("continue_stay")) }
                        }
                        Row(horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                            OutlinedButton({ dlg = "transfer" }, Modifier.weight(1f)) { Text(tr("transfer")) }
                            Button({ dlg = "checkout" }, Modifier.weight(1f), colors = ButtonDefaults.buttonColors(containerColor = Bad)) { Text(tr("checkout")) }
                        }
                    }
                }
            }
            item { SectionTitle(tr("payments")) }
            if (payments.isEmpty()) item { Text(tr("none"), color = Color.Gray) }
            items(payments.size) { i -> val p = payments[i]
                H8Card { Row(verticalAlignment = Alignment.CenterVertically) {
                    Column(Modifier.weight(1f)) { Text(money(p.d("amount")), fontWeight = FontWeight.Bold, color = Good); Text("${p.s("payment_date")} • ${p.s("method")} • ${p.s("payment_no")}", fontSize = 12.sp, color = Color.Gray); if (p.s("reference_no").isNotBlank()) Text(p.s("reference_no"), fontSize = 12.sp, color = Color.Gray) }
                    if (admin) TextButton({ target = p.i("id"); dlg = "delpay" }) { Text(tr("delete"), color = Bad) }
                } }
            }
            item { SectionTitle(tr("bills")) }
            if (bills.isEmpty()) item { Text(tr("none"), color = Color.Gray) }
            items(bills.size) { i -> val b = bills[i]
                H8Card { Row(verticalAlignment = Alignment.CenterVertically) {
                    Column(Modifier.weight(1f)) { Text("${b.s("description")} — ${money(b.d("amount"))}", fontWeight = FontWeight.SemiBold); Text("${b.s("bill_date")} • ${b.s("category")} • ${b.s("bill_no")}", fontSize = 12.sp, color = Color.Gray) }
                    if (admin) TextButton({ target = b.i("id"); dlg = "delbill" }) { Text(tr("delete"), color = Bad) }
                } }
            }
            if (transfers.isNotEmpty()) { item { SectionTitle(tr("transfers")) }; items(transfers.size) { i -> val t = transfers[i]; H8Card { Text("${t.s("old_room")} → ${t.s("new_room")}", fontWeight = FontWeight.SemiBold); Text("${t.s("transfer_date")} ${t.s("transfer_time").take(5)} • ${t.s("reason")} • ${t.s("who")}", fontSize = 12.sp, color = Color.Gray) } } }
            if (exts.isNotEmpty()) { item { SectionTitle(tr("extensions")) }; items(exts.size) { i -> val e = exts[i]; H8Card { Text("+${e.i("added_nights")} → ${e.i("new_nights")} ${tr("nights")}", fontWeight = FontWeight.SemiBold); Text("${e.s("created_at")} • ${e.s("reason")} • ${e.s("who")}", fontSize = 12.sp, color = Color.Gray) } } }
            if (logs.isNotEmpty()) { item { SectionTitle(tr("history")) }; items(logs.size) { i -> val x = logs[i]; Text("${x.s("created_at")} — ${x.s("action")}: ${x.s("details")} (${x.s("who")})", fontSize = 12.sp, color = Color.DarkGray, modifier = Modifier.padding(vertical = 2.dp)) } }
            item { Spacer(Modifier.height(30.dp)) }
        }

        fun call(route: String, v: Map<String, String>, extra: Map<String, Any?> = emptyMap()) = scope.act(ctx, tr("saved"), done) { Api.call(route, mapOf<String, Any?>("guest_id" to id) + extra + v) }
        when (dlg) {
            "pay" -> FormDialog(tr("add_payment"), listOf(F("amount", tr("amount"), "number", required = true), F("method", tr("method"), "select", methods), F("reference_no", tr("reference")), F("payment_date", tr("today"), "date"), F("note", tr("notes"))),
                mapOf("amount" to (if (g.d("pending") > 0) g.d("pending").toString() else ""), "method" to "Cash", "payment_date" to today()), { dlg = "" }) { call("payment_add", it) }
            "bill" -> FormDialog(tr("add_bill"), listOf(F("description", tr("description"), required = true), F("category", tr("category")), F("amount", tr("amount"), "number", required = true), F("bill_date", tr("today"), "date")), mapOf("bill_date" to today()), { dlg = "" }) { call("bill_add", it) }
            "extend" -> FormDialog(tr("continue_stay"), listOf(F("additional_nights", tr("extra_nights"), "number", required = true), F("reason", tr("reason"))), mapOf("additional_nights" to "1"), { dlg = "" }) { call("extend", it) }
            "transfer" -> TransferDialog({ dlg = "" }) { call("transfer", it) }
            "checkout" -> ConfirmDialog(tr("checkout_confirm"), { dlg = "" }) { call("checkout", emptyMap()) }
            "delpay" -> ConfirmDialog(tr("confirm_delete"), { dlg = "" }) { scope.act(ctx, tr("saved"), done) { Api.call("payment_delete", mapOf("payment_id" to target)) } }
            "delbill" -> ConfirmDialog(tr("confirm_delete"), { dlg = "" }) { scope.act(ctx, tr("saved"), done) { Api.call("bill_delete", mapOf("bill_id" to target)) } }
        }
    }
}

@Composable
fun TransferDialog(onDismiss: () -> Unit, onSave: (Map<String, String>) -> Unit) {
    val l = rememberLoader(Unit) { Api.call("rooms").getJSONArray("rooms").objs().filter { it.s("status") == "available" } }
    when (val s = l.state) {
        is UiState.Ok -> if (s.v.isEmpty()) AlertDialog(onDismiss, confirmButton = { TextButton(onDismiss) { Text("OK") } }, text = { Text(tr("no_room")) })
        else FormDialog(tr("transfer"), listOf(F("new_room", tr("room"), "select", s.v.map { it.s("id") to "${it.s("room_number")} (${it.s("room_type")}) ${money(it.d("price_per_night"))}" }, required = true), F("reason", tr("reason"))), emptyMap(), onDismiss, onSave)
        is UiState.Err -> AlertDialog(onDismiss, confirmButton = { TextButton(onDismiss) { Text("OK") } }, text = { Text(s.msg) })
        else -> Dialog0()
    }
}
@Composable private fun Dialog0() = androidx.compose.ui.window.Dialog({}) { CircularProgressIndicator() }

// ───────────────────────── Check-in / edit guest ─────────────────────────
@Composable
fun GuestFormScreen(id: Int?, onDone: (Int) -> Unit) {
    val existing = rememberLoader(id) { if (id != null) Api.call("guest", mapOf("id" to id)).getJSONObject("guest") else null }
    val rooms = rememberLoader(Unit) { Api.call("rooms").getJSONArray("rooms").objs().filter { it.s("status") == "available" } }
    existing.Content { g -> rooms.Content { rs -> GuestFormBody(id, g, rs, onDone) } }
}

@Composable
private fun GuestFormBody(id: Int?, g: JSONObject?, rooms: List<JSONObject>, onDone: (Int) -> Unit) {
    val ctx = LocalContext.current; val scope = rememberCoroutineScope()
    val keys = listOf("full_name", "mobile", "alternate_mobile", "email", "gender", "address", "city", "state", "country", "nationality", "id_type", "id_number", "adults", "children", "purpose", "notes", "booking_site", "expected_checkout")
    val v = remember { mutableStateMapOf<String, String>().apply {
        keys.forEach { put(it, g?.s(it) ?: "") }
        put("booking_source_type", g?.s("booking_source_type")?.ifBlank { "direct" } ?: "direct")
        put("agreed_price_per_night", g?.let { it.d("agreed_price_per_night").toString() } ?: "")
        if (g == null) { put("checkin_date", today()); put("nights", "1"); put("adults", "1"); put("children", "0"); put("country", "India") } else { if (get("adults").isNullOrBlank()) put("adults", "1") }
    } }
    var found by remember { mutableStateOf(false) }
    var busy by remember { mutableStateOf(false) }
    val mobile = v["mobile"] ?: ""
    LaunchedEffect(mobile) {
        if (id == null && mobile.filter { it.isDigit() }.length >= 10) {
            delay(500)
            try {
                val j = Api.call("guest_lookup", mapOf("mobile" to mobile))
                if (j.optBoolean("found")) { val o = j.getJSONObject("guest"); listOf("full_name", "alternate_mobile", "email", "gender", "address", "city", "state", "country", "nationality", "id_type", "id_number").forEach { k -> if ((v[k] ?: "").isBlank()) v[k] = o.s(k) }; found = true }
            } catch (_: Exception) {}
        }
    }
    val genders = listOf("Male", "Female", "Other").map { it to it }
    val fields = buildList {
        add(F("mobile", tr("mobile"), required = true)); add(F("full_name", tr("name"), required = true))
        if (id == null) {
            add(F("room_id", tr("room"), "select", rooms.map { it.s("id") to "${it.s("room_number")} • ${it.s("room_type")} • ${money(it.d("price_per_night"))}" }, required = true))
            add(F("checkin_date", tr("checkin_date"), "date")); add(F("nights", tr("nights"), "number"))
        }
        add(F("agreed_price_per_night", tr("rate"), "number")); add(F("expected_checkout", tr("expected_out"), "date"))
        add(F("booking_source_type", tr("status"), "select", listOf("direct" to tr("direct"), "online" to tr("online"))))
        if (v["booking_source_type"] == "online") add(F("booking_site", tr("booking_site")))
        add(F("adults", tr("adults"), "number")); add(F("children", tr("children"), "number"))
        add(F("alternate_mobile", tr("alt_mobile"))); add(F("email", tr("email"))); add(F("gender", tr("gender"), "select", genders))
        add(F("address", tr("address"), "multiline")); add(F("city", tr("city"))); add(F("state", tr("state")))
        add(F("id_type", tr("id_type"))); add(F("id_number", tr("id_number"))); add(F("purpose", tr("purpose"))); add(F("notes", tr("notes"), "multiline"))
    }
    Column(Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(14.dp)) {
        if (found) Text(tr("returning"), color = Good, fontSize = 13.sp, modifier = Modifier.padding(bottom = 8.dp))
        FormFields(fields, v)
        Button({
            if ((v["full_name"] ?: "").isBlank() || (v["mobile"] ?: "").isBlank() || (id == null && (v["room_id"] ?: "").isBlank())) { toast(ctx, tr("required")); return@Button }
            busy = true
            scope.act(ctx, tr("saved")) {
                try {
                    val p = mutableMapOf<String, Any?>(); p.putAll(v); if (id != null) p["id"] = id
                    val j = Api.call("guest_save", p); onDone(j.getInt("id"))
                } finally { busy = false }
            }.invokeOnCompletion { busy = false }
        }, Modifier.fillMaxWidth().height(52.dp), enabled = !busy) { Text(tr("save")) }
        Spacer(Modifier.height(40.dp))
    }
}
