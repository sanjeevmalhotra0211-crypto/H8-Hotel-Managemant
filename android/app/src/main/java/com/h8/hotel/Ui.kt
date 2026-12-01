@file:OptIn(ExperimentalMaterial3Api::class)

package com.h8.hotel

import android.app.DatePickerDialog
import android.content.Context
import android.content.Intent
import android.graphics.Canvas as AndroidCanvas
import android.graphics.Color as AColor
import android.graphics.Paint
import android.graphics.Typeface
import android.graphics.pdf.PdfDocument
import android.widget.Toast
import androidx.compose.foundation.Canvas
import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.DateRange
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.geometry.Offset
import androidx.compose.ui.geometry.Size
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.toArgb
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.input.PasswordVisualTransformation
import androidx.compose.ui.text.input.VisualTransformation
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.core.content.FileProvider
import kotlinx.coroutines.CancellationException
import kotlinx.coroutines.CoroutineScope
import kotlinx.coroutines.launch
import java.io.File
import java.text.SimpleDateFormat
import java.util.Calendar
import java.util.Date
import java.util.Locale

val Navy = Color(0xFF142A62)
val Gold = Color(0xFFF5B83D)
val Bg = Color(0xFFF4F6FB)
val Good = Color(0xFF16A34A)
val Bad = Color(0xFFDC2626)
val Warn = Color(0xFFD97706)

@Composable
fun H8Theme(content: @Composable () -> Unit) {
    MaterialTheme(
        colorScheme = lightColorScheme(primary = Navy, onPrimary = Color.White, secondary = Gold, onSecondary = Navy,
            background = Bg, surface = Color.White, primaryContainer = Color(0xFFE3E9FA), onPrimaryContainer = Navy),
        content = content
    )
}

fun toast(ctx: Context, m: String) = Toast.makeText(ctx, m, Toast.LENGTH_LONG).show()
fun today(): String = SimpleDateFormat("yyyy-MM-dd", Locale.US).format(Date())
fun monthStart(): String = today().substring(0, 8) + "01"

/** Run a server action; shows the error message in a toast if it fails. */
fun CoroutineScope.act(ctx: Context, ok: String? = null, done: () -> Unit = {}, block: suspend () -> Unit) = launch {
    try { block(); if (ok != null) toast(ctx, ok); done() }
    catch (e: CancellationException) { throw e }
    catch (e: Exception) { toast(ctx, e.message ?: "Error") }
}

sealed interface UiState<out T> {
    data object Loading : UiState<Nothing>
    data class Ok<T>(val v: T) : UiState<T>
    data class Err(val msg: String) : UiState<Nothing>
}
class Loader<T>(val state: UiState<T>, val reload: () -> Unit)

@Composable
fun <T> rememberLoader(key: Any? = Unit, fetch: suspend () -> T): Loader<T> {
    var tick by remember { mutableIntStateOf(0) }
    val st = produceState<UiState<T>>(UiState.Loading, key, tick) {
        try { value = UiState.Ok(fetch()) }
        catch (e: CancellationException) { throw e }
        catch (e: Exception) { value = UiState.Err(e.message ?: "Error") }
    }
    return Loader(st.value) { tick++ }
}

@Composable
fun <T> Loader<T>.Content(content: @Composable (T) -> Unit) {
    when (val s = state) {
        is UiState.Loading -> Box(Modifier.fillMaxSize(), Alignment.Center) { CircularProgressIndicator() }
        is UiState.Err -> Column(Modifier.fillMaxSize().padding(24.dp), Arrangement.Center, Alignment.CenterHorizontally) {
            Text(s.msg, color = Bad)
            Spacer(Modifier.height(12.dp))
            Button(onClick = reload) { Text(tr("retry")) }
        }
        is UiState.Ok -> content(s.v)
    }
}

@Composable
fun Empty() = Box(Modifier.fillMaxWidth().padding(40.dp), Alignment.Center) { Text(tr("none"), color = Color.Gray) }

@Composable
fun H8Card(modifier: Modifier = Modifier, onClick: (() -> Unit)? = null, content: @Composable ColumnScope.() -> Unit) {
    val m = modifier.fillMaxWidth()
    if (onClick != null) Card(onClick, m, shape = RoundedCornerShape(16.dp), colors = CardDefaults.cardColors(containerColor = Color.White), elevation = CardDefaults.cardElevation(2.dp)) { Column(Modifier.padding(14.dp), content = content) }
    else Card(m, shape = RoundedCornerShape(16.dp), colors = CardDefaults.cardColors(containerColor = Color.White), elevation = CardDefaults.cardElevation(2.dp)) { Column(Modifier.padding(14.dp), content = content) }
}

@Composable
fun Tag(text: String, color: Color) = Surface(color = color.copy(alpha = 0.14f), shape = RoundedCornerShape(50)) {
    Text(text, Modifier.padding(horizontal = 10.dp, vertical = 3.dp), color = color, fontSize = 12.sp, fontWeight = FontWeight.SemiBold)
}

@Composable
fun Kv(k: String, v: String, valueColor: Color = Color.Unspecified) = Row(Modifier.fillMaxWidth().padding(vertical = 2.dp), Arrangement.SpaceBetween) {
    Text(k, color = Color.Gray, fontSize = 13.sp)
    Spacer(Modifier.width(12.dp))
    Text(v, fontWeight = FontWeight.Medium, fontSize = 13.sp, color = valueColor, maxLines = 2, overflow = TextOverflow.Ellipsis)
}

@Composable
fun SectionTitle(t: String) = Text(t, fontWeight = FontWeight.Bold, fontSize = 16.sp, color = Navy, modifier = Modifier.padding(top = 14.dp, bottom = 6.dp))

@Composable
fun StatCard(label: String, value: String, tint: Color, modifier: Modifier = Modifier, onClick: () -> Unit) {
    Card(onClick, modifier, shape = RoundedCornerShape(16.dp), colors = CardDefaults.cardColors(containerColor = Color.White), elevation = CardDefaults.cardElevation(2.dp)) {
        Column(Modifier.padding(14.dp)) {
            Box(Modifier.size(8.dp, 28.dp).background(tint, RoundedCornerShape(4.dp)))
            Spacer(Modifier.height(8.dp))
            Text(value, fontSize = 22.sp, fontWeight = FontWeight.Bold, color = Navy)
            Text(label, fontSize = 12.sp, color = Color.Gray, maxLines = 2)
        }
    }
}

@Composable
fun BarChart(data: List<Pair<String, Double>>, modifier: Modifier = Modifier) {
    val max = (data.maxOfOrNull { it.second } ?: 0.0).coerceAtLeast(1.0)
    Column(modifier) {
        Canvas(Modifier.fillMaxWidth().height(110.dp)) {
            val n = data.size.coerceAtLeast(1); val slot = size.width / n; val bw = slot * 0.55f
            data.forEachIndexed { i, (_, v) ->
                val h = (v / max).toFloat() * size.height
                drawRect(Gold, Offset(i * slot + (slot - bw) / 2, size.height - h), Size(bw, h.coerceAtLeast(2f)))
            }
        }
        Row(Modifier.fillMaxWidth()) { data.forEach { Text(it.first, Modifier.weight(1f), fontSize = 10.sp, color = Color.Gray, textAlign = androidx.compose.ui.text.style.TextAlign.Center) } }
    }
}

fun pickDate(ctx: Context, cur: String, onPick: (String) -> Unit) {
    val c = Calendar.getInstance()
    runCatching { SimpleDateFormat("yyyy-MM-dd", Locale.US).parse(cur)?.let { c.time = it } }
    DatePickerDialog(ctx, { _, y, m, d -> onPick(String.format(Locale.US, "%04d-%02d-%02d", y, m + 1, d)) }, c[Calendar.YEAR], c[Calendar.MONTH], c[Calendar.DAY_OF_MONTH]).show()
}

@Composable
fun DateBox(label: String, value: String, modifier: Modifier = Modifier, onChange: (String) -> Unit) {
    val ctx = LocalContext.current
    OutlinedTextField(value, onChange, modifier.fillMaxWidth(), label = { Text(label) }, singleLine = true,
        trailingIcon = { IconButton({ pickDate(ctx, value, onChange) }) { Icon(Icons.Filled.DateRange, null) } })
}

/** kind: text | number | password | date | select | multiline */
data class F(val key: String, val label: String, val kind: String = "text", val options: List<Pair<String, String>> = emptyList(), val required: Boolean = false)

@Composable
fun FormFields(fields: List<F>, values: MutableMap<String, String>) {
    fields.forEach { f ->
        val v = values[f.key] ?: ""
        val lab = f.label + if (f.required) " *" else ""
        when (f.kind) {
            "date" -> DateBox(lab, v) { values[f.key] = it }
            "select" -> {
                var open by remember { mutableStateOf(false) }
                ExposedDropdownMenuBox(open, { open = it }) {
                    OutlinedTextField(f.options.firstOrNull { it.first == v }?.second ?: v, {}, Modifier.menuAnchor().fillMaxWidth(), readOnly = true, label = { Text(lab) },
                        trailingIcon = { ExposedDropdownMenuDefaults.TrailingIcon(open) })
                    ExposedDropdownMenu(open, { open = false }) {
                        f.options.forEach { (k, l) -> DropdownMenuItem(text = { Text(l) }, onClick = { values[f.key] = k; open = false }) }
                    }
                }
            }
            else -> OutlinedTextField(v, { values[f.key] = it }, Modifier.fillMaxWidth(), label = { Text(lab) },
                singleLine = f.kind != "multiline", minLines = if (f.kind == "multiline") 2 else 1,
                visualTransformation = if (f.kind == "password") PasswordVisualTransformation() else VisualTransformation.None,
                keyboardOptions = KeyboardOptions(keyboardType = when (f.kind) { "number" -> KeyboardType.Decimal; "password" -> KeyboardType.Password; else -> KeyboardType.Text }))
        }
        Spacer(Modifier.height(8.dp))
    }
}

@Composable
fun FormDialog(title: String, fields: List<F>, initial: Map<String, String>, onDismiss: () -> Unit, onSave: (Map<String, String>) -> Unit) {
    val ctx = LocalContext.current
    val values = remember { mutableStateMapOf<String, String>().apply { putAll(initial) } }
    AlertDialog(onDismissRequest = onDismiss, title = { Text(title) },
        text = { Column(Modifier.verticalScroll(rememberScrollState())) { FormFields(fields, values) } },
        confirmButton = { Button({
            if (fields.any { it.required && (values[it.key] ?: "").isBlank() }) toast(ctx, tr("required")) else onSave(values.toMap())
        }) { Text(tr("save")) } },
        dismissButton = { TextButton(onDismiss) { Text(tr("cancel")) } })
}

@Composable
fun ConfirmDialog(text: String, onDismiss: () -> Unit, onYes: () -> Unit) = AlertDialog(onDismissRequest = onDismiss, text = { Text(text) },
    confirmButton = { Button(onYes) { Text(tr("yes")) } }, dismissButton = { TextButton(onDismiss) { Text(tr("cancel")) } })

@Composable
fun LangPicker() = Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
    Lang.options.forEach { (c, n) -> FilterChip(Lang.code == c, { Session.saveLang(c) }, { Text(n) }) }
}

fun shareFile(ctx: Context, f: File, mime: String) {
    val uri = FileProvider.getUriForFile(ctx, ctx.packageName + ".files", f)
    val i = Intent(Intent.ACTION_SEND).apply { type = mime; putExtra(Intent.EXTRA_STREAM, uri); addFlags(Intent.FLAG_GRANT_READ_URI_PERMISSION) }
    ctx.startActivity(Intent.createChooser(i, null))
}

/** Branded PDF with real data: header band, table with repeated headings, date and page numbers. */
object PdfExport {
    fun make(ctx: Context, title: String, headers: List<String>, rows: List<List<String>>): File {
        val w = 842; val h = 595; val mx = 28f
        val doc = PdfDocument()
        val hotel = Paint().apply { color = Gold.toArgb(); textSize = 16f; typeface = Typeface.DEFAULT_BOLD; isAntiAlias = true }
        val white = Paint().apply { color = AColor.WHITE; textSize = 10f; isAntiAlias = true }
        val head = Paint().apply { color = AColor.WHITE; textSize = 8.5f; typeface = Typeface.DEFAULT_BOLD; isAntiAlias = true }
        val body = Paint().apply { color = AColor.rgb(30, 41, 59); textSize = 8f; isAntiAlias = true }
        val band = Paint().apply { color = Navy.toArgb() }
        val zebra = Paint().apply { color = AColor.rgb(240, 243, 250) }
        val colW = (w - 2 * mx) / headers.size
        val rowH = 18f; val top = 78f; val perPage = ((h - top - 34f) / rowH).toInt() - 1
        val pages = ((rows.size + perPage - 1) / perPage).coerceAtLeast(1)
        val stamp = SimpleDateFormat("dd MMM yyyy HH:mm", Locale.US).format(Date())
        fun fit(p: Paint, t: String): String { val n = p.breakText(t, true, colW - 8, null); return if (n < t.length) t.substring(0, (n - 1).coerceAtLeast(0)) + "…" else t }
        for (pg in 0 until pages) {
            val page = doc.startPage(PdfDocument.PageInfo.Builder(w, h, pg + 1).create()); val c: AndroidCanvas = page.canvas
            c.drawRect(0f, 0f, w.toFloat(), 52f, band)
            c.drawText("H8 Hotel Management", mx, 24f, hotel)
            c.drawText("$title   •   $stamp", mx, 42f, white)
            c.drawRect(mx, top - 4f, w - mx, top - 4f + rowH, band)
            headers.forEachIndexed { i, t -> c.drawText(fit(head, t), mx + i * colW + 4, top + 9f, head) }
            val slice = rows.drop(pg * perPage).take(perPage)
            slice.forEachIndexed { r, row ->
                val y = top - 4f + rowH * (r + 1)
                if (r % 2 == 1) c.drawRect(mx, y, w - mx, y + rowH, zebra)
                row.forEachIndexed { i, t -> c.drawText(fit(body, t), mx + i * colW + 4, y + 12f, body) }
            }
            if (rows.isEmpty()) c.drawText(tr("none"), mx + 4, top + 30f, body)
            c.drawText("Page ${pg + 1} / $pages   •   ${rows.size} records", mx, h - 16f, body)
            doc.finishPage(page)
        }
        val f = File(File(ctx.cacheDir, "exports").apply { mkdirs() }, "h8_${title.replace(Regex("[^A-Za-z0-9]+"), "_")}_${System.currentTimeMillis()}.pdf")
        f.outputStream().use { doc.writeTo(it) }; doc.close(); return f
    }
}

@Composable
fun ExportBar(excelWhat: String?, from: String = "2000-01-01", to: String = today(), pdfTitle: String, headers: List<String>, rows: () -> List<List<String>>) {
    val ctx = LocalContext.current; val scope = rememberCoroutineScope()
    var busy by remember { mutableStateOf(false) }
    Row(Modifier.fillMaxWidth().padding(horizontal = 12.dp), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
        if (excelWhat != null) OutlinedButton({
            busy = true
            scope.act(ctx, done = { busy = false }) { val f = Api.downloadXlsx(ctx, excelWhat, from, to); shareFile(ctx, f, "application/vnd.openxmlformats-officedocument.spreadsheetml.sheet") }.invokeOnCompletion { busy = false }
        }, enabled = !busy) { Text("⬇ " + tr("excel")) }
        OutlinedButton({
            scope.act(ctx) { shareFile(ctx, PdfExport.make(ctx, pdfTitle, headers, rows()), "application/pdf") }
        }) { Text("⬇ " + tr("pdf")) }
    }
}
