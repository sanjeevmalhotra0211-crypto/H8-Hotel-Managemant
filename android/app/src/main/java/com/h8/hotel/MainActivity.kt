@file:OptIn(ExperimentalMaterial3Api::class)

package com.h8.hotel

import android.os.Bundle
import androidx.activity.ComponentActivity
import androidx.activity.compose.BackHandler
import androidx.activity.compose.setContent
import androidx.compose.foundation.Image
import androidx.compose.foundation.background
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.*
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import kotlinx.coroutines.launch

class MainActivity : ComponentActivity() {
    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        Session.init(applicationContext)
        setContent { H8Theme { if (Session.role.isEmpty()) LoginScreen() else Shell() } }
    }
}

private class NavItem(val key: String, val icon: ImageVector, val screen: Screen, val adminOnly: Boolean = false)

@Composable
fun Shell() {
    val stack = remember { mutableStateListOf<Screen>(Screen.Dashboard) }
    val screen = stack.last()
    val drawer = rememberDrawerState(DrawerValue.Closed); val scope = rememberCoroutineScope()
    val ctx = androidx.compose.ui.platform.LocalContext.current
    fun push(s: Screen) { if (stack.last() != s) stack.add(s) }
    fun root(s: Screen) { stack.clear(); stack.add(s) }
    fun pop() { if (stack.size > 1) stack.removeAt(stack.lastIndex) }

    // Session expired on the server (token invalid): go back to login.
    LaunchedEffect(Session.expired) { if (Session.expired) { Session.clear(Session.role); Session.expired = false; toast(ctx, "Session expired. Please login again.") } }
    // Role changed (switch panel): start again from the dashboard.
    LaunchedEffect(Session.role) { root(Screen.Dashboard) }
    BackHandler(drawer.isOpen) { scope.launch { drawer.close() } }
    BackHandler(!drawer.isOpen && stack.size > 1) { pop() }

    val items = listOf(
        NavItem("dashboard", Icons.Filled.Dashboard, Screen.Dashboard), NavItem("new_checkin", Icons.Filled.PersonAdd, Screen.GuestForm(null)),
        NavItem("guests", Icons.Filled.People, Screen.Guests("total")), NavItem("rooms", Icons.Filled.MeetingRoom, Screen.Rooms("all")),
        NavItem("payments", Icons.Filled.Payments, Screen.Payments(false)), NavItem("bills", Icons.Filled.Receipt, Screen.Bills),
        NavItem("expenses", Icons.Filled.MoneyOff, Screen.Expenses("month")),
        NavItem("agents", Icons.Filled.SupervisorAccount, Screen.Agents, true), NavItem("reports", Icons.Filled.Assessment, Screen.Reports, true),
        NavItem("activity", Icons.Filled.History, Screen.Activity, true), NavItem("settings", Icons.Filled.Settings, Screen.Settings, true),
        NavItem("account", Icons.Filled.AccountCircle, Screen.Account),
    ).filter { !it.adminOnly || Session.role == "admin" }

    val title = when (screen) {
        Screen.Dashboard -> tr("dashboard"); is Screen.Guests -> tr("guests"); is Screen.Guest -> tr("guests")
        is Screen.GuestForm -> tr("new_checkin"); is Screen.Rooms -> tr("rooms"); is Screen.Payments -> tr("payments")
        Screen.Bills -> tr("bills"); is Screen.Expenses -> tr("expenses"); Screen.Agents -> tr("agents"); Screen.Reports -> tr("reports")
        Screen.Activity -> tr("activity"); Screen.Settings -> tr("settings"); Screen.Account -> tr("account")
    }
    val other = if (Session.role == "admin") "agent" else "admin"

    ModalNavigationDrawer(drawerState = drawer, gesturesEnabled = true, drawerContent = {
        ModalDrawerSheet {
            Row(Modifier.background(Navy).fillMaxWidth().padding(18.dp), verticalAlignment = Alignment.CenterVertically) {
                Image(painterResource(R.drawable.ic_launcher_foreground), null, Modifier.size(56.dp).clip(RoundedCornerShape(14.dp)).background(Color(0xFF142A62)))
                Spacer(Modifier.width(12.dp))
                Column { Text("H8 Hotel", color = Gold, fontWeight = FontWeight.Bold, fontSize = 18.sp); Text("${Session.userName} • ${tr(Session.role)}", color = Color.White, fontSize = 12.sp) }
            }
            items.forEach { it ->
                NavigationDrawerItem(label = { Text(tr(it.key)) }, icon = { Icon(it.icon, null) }, selected = screen::class == it.screen::class && it.key != "new_checkin",
                    onClick = { scope.launch { drawer.close() }; if (it.screen is Screen.GuestForm) push(it.screen) else root(it.screen) }, modifier = Modifier.padding(horizontal = 8.dp))
            }
        }
    }) {
        Scaffold(topBar = {
            TopAppBar(title = { Text(title, maxLines = 1) },
                navigationIcon = {
                    if (stack.size > 1) IconButton({ pop() }) { Icon(Icons.Filled.ArrowBack, null) }
                    else IconButton({ scope.launch { drawer.open() } }) { Icon(Icons.Filled.Menu, null) }
                },
                actions = {
                    // Switch between Admin and Agent panel (saved sessions switch instantly, otherwise the login screen opens).
                    TextButton({ if (Session.hasSession(other)) Session.activate(other) else Session.role = "" }) {
                        Icon(Icons.Filled.SwapHoriz, null, tint = Gold); Spacer(Modifier.width(4.dp)); Text(tr(other), color = Color.White)
                    }
                },
                colors = TopAppBarDefaults.topAppBarColors(containerColor = Navy, titleContentColor = Color.White, navigationIconContentColor = Color.White, actionIconContentColor = Color.White))
        }, containerColor = Bg) { pad ->
            Box(Modifier.padding(pad).fillMaxSize()) {
                key(Session.role, Lang.code) {
                    when (val s = screen) {
                        Screen.Dashboard -> DashboardScreen(::push)
                        is Screen.Guests -> GuestsScreen(s.view, ::push)
                        is Screen.Guest -> GuestScreen(s.id, ::push, ::pop)
                        is Screen.GuestForm -> GuestFormScreen(s.id) { id -> pop(); if (s.id == null) push(Screen.Guest(id)) }
                        is Screen.Rooms -> RoomsScreen(s.filter, ::push)
                        is Screen.Payments -> PaymentsScreen(s.today, ::push)
                        Screen.Bills -> BillsScreen(::push)
                        is Screen.Expenses -> ExpensesScreen(s.range)
                        Screen.Agents -> AgentsScreen()
                        Screen.Reports -> ReportsScreen(::push)
                        Screen.Activity -> ActivityScreen()
                        Screen.Settings -> SettingsScreen()
                        Screen.Account -> AccountScreen()
                    }
                }
            }
        }
    }
}
