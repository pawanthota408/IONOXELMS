package com.Ionoxetechlms.ui.dashboard

import android.content.Intent
import android.net.Uri
import androidx.activity.compose.BackHandler
import androidx.compose.foundation.BorderStroke
import androidx.compose.foundation.Image
import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.filled.ArrowForward
import androidx.compose.material.icons.automirrored.filled.Assignment
import androidx.compose.material.icons.automirrored.filled.Help
import androidx.compose.material.icons.automirrored.filled.MenuBook
import androidx.compose.material.icons.filled.Book
import androidx.compose.material.icons.filled.CalendarMonth
import androidx.compose.material.icons.filled.Home
import androidx.compose.material.icons.filled.Notifications
import androidx.compose.material.icons.filled.Person
import androidx.compose.material.icons.filled.Videocam
import androidx.compose.material3.Badge
import androidx.compose.material3.BadgedBox
import androidx.compose.material3.Button
import androidx.compose.material3.ButtonDefaults
import androidx.compose.material3.Card
import androidx.compose.material3.CardDefaults
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.ExperimentalMaterial3Api
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.NavigationBar
import androidx.compose.material3.NavigationBarItem
import androidx.compose.material3.NavigationBarItemDefaults
import androidx.compose.material3.Scaffold
import androidx.compose.material3.Surface
import androidx.compose.material3.Text
import androidx.compose.material3.TopAppBar
import androidx.compose.material3.TopAppBarDefaults
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.tooling.preview.Preview
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.Ionoxetechlms.R
import com.Ionoxetechlms.data.api.ApiClient
import com.Ionoxetechlms.data.api.CourseItem
import com.Ionoxetechlms.data.api.DashboardResponse
import com.Ionoxetechlms.data.api.JobItem
import com.Ionoxetechlms.data.api.NextClass
import com.Ionoxetechlms.data.api.ScheduleItem
import com.Ionoxetechlms.ui.assignments.AssignmentsScreen
import com.Ionoxetechlms.ui.attendance.AttendanceScreen
import com.Ionoxetechlms.ui.courses.MyCoursesScreen
import com.Ionoxetechlms.ui.profile.ProfileScreen
import com.Ionoxetechlms.ui.theme.IONOXELMSTheme
import com.Ionoxetechlms.ui.theme.ProfessionalGreen
import kotlinx.coroutines.launch

val BrandGreen = Color(0xFF16A34A)
val BrandGreenDark = Color(0xFF15803D)
val BrandGreenBg = Color(0xFFF0FDF4)
val BrandGreenBorder = Color(0x3316A34A)
val AccentPurple = Color(0xFF7C3AED)
val PurpleBg = Color(0xFFF5F3FF)
val AccentCyan = Color(0xFF0891B2)
val CyanBg = Color(0xFFECFEFF)
val NavyDark = Color(0xFF0F172A)

/**
 * Student Dashboard Screen for Ionoxetech LMS Application
 * Primary Brand = Green #16A34A with balanced multi-color accents
 */
@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun DashboardScreen(
    studentId: Int = 999,
    studentName: String = "Student",
    selectedTab: Int = 0,
    onTabChanged: (Int) -> Unit = {},
    onLogoutClick: () -> Unit = {},
    onAssignmentClick: (Int, String) -> Unit = { _, _ -> },
    onCertificatesClick: () -> Unit = {},
    onOpenLiveClass: (String) -> Unit = {},
    onCourseClick: (Int) -> Unit = {}
) {
    val context = LocalContext.current
    val coroutineScope = rememberCoroutineScope()

    var showOnlyEnrolledCourses by rememberSaveable { mutableStateOf(false) }
    var isLoading by remember { mutableStateOf(true) }
    var dashboardData by remember { mutableStateOf<DashboardResponse?>(null) }

    // 1-step back navigation handler: when on tabs 1..4, back key returns to Home (Tab 0)
    BackHandler(enabled = selectedTab != 0) {
        onTabChanged(0)
    }

    // Fetch live dashboard data from API
    BackHandler(enabled = selectedTab != 0) {
        showOnlyEnrolledCourses = false
        onTabChanged(0)
    }

    LaunchedEffect(studentId) {
        coroutineScope.launch {
            try {
                val res = ApiClient.apiService.getDashboard(studentId)
                isLoading = false
                if (res.isSuccessful && res.body() != null) {
                    dashboardData = res.body()
                } else {
                    dashboardData = createMockDashboardData(studentName)
                }
            } catch (_: Exception) {
                isLoading = false
                dashboardData = createMockDashboardData(studentName)
            }
        }
    }

    DashboardContent(
        studentId = studentId,
        isLoading = isLoading,
        dashboardData = dashboardData ?: createMockDashboardData(studentName),
        selectedTab = selectedTab,
        showOnlyEnrolledCourses = showOnlyEnrolledCourses,
        onOpenMyCourses = {
            showOnlyEnrolledCourses = true
            onTabChanged(5)
        },
        onTabSelected = {
            showOnlyEnrolledCourses = false
            onTabChanged(it)
        },
        onLogoutClick = onLogoutClick,
        onAssignmentClick = onAssignmentClick,
        onCertificatesClick = onCertificatesClick,
        onCourseClick = onCourseClick,
        onJoinMeetingClick = { link ->
            if (!link.isNullOrBlank()) {
                onOpenLiveClass(link)
            }
        }
    )
}

/**
 * Content Layout for Dashboard
 */
@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun DashboardContent(
    studentId: Int = 999,
    isLoading: Boolean = false,
    dashboardData: DashboardResponse,
    selectedTab: Int = 0,
    showOnlyEnrolledCourses: Boolean = false,
    onOpenMyCourses: () -> Unit = {},
    onTabSelected: (Int) -> Unit = {},
    onLogoutClick: () -> Unit = {},
    onAssignmentClick: (Int, String) -> Unit = { _, _ -> },
    onCertificatesClick: () -> Unit = {},
    onOpenLiveClass: (String) -> Unit = {},
    onCourseClick: (Int) -> Unit = {},
    onJoinMeetingClick: (String?) -> Unit = {}
) {
    Scaffold(
        topBar = {
            TopAppBar(
                title = {
                    Row(
                        verticalAlignment = Alignment.CenterVertically,
                        horizontalArrangement = Arrangement.spacedBy(8.dp)
                    ) {
                        Image(
                            painter = painterResource(id = R.drawable.in_logo),
                            contentDescription = "Ionoxe Logo",
                            modifier = Modifier.size(36.dp)
                        )
                        Text(
                            text = "IONOXE LMS",
                            fontSize = 17.sp,
                            fontWeight = FontWeight.Bold,
                            color = NavyDark
                        )
                    }
                },
                actions = {
                    val notifCount = dashboardData.notifCount
                    IconButton(onClick = { }) {
                        BadgedBox(
                            badge = {
                                if (notifCount > 0) {
                                    Badge(containerColor = BrandGreen) {
                                        Text(text = notifCount.toString(), color = Color.White)
                                    }
                                }
                            }
                        ) {
                            Icon(
                                imageVector = Icons.Default.Notifications,
                                contentDescription = "Notifications",
                                tint = Color(0xFF475569)
                            )
                        }
                    }

                    // Student Avatar Circle
                    Box(
                        modifier = Modifier
                            .padding(end = 12.dp)
                            .size(36.dp)
                            .clip(CircleShape)
                            .background(BrandGreen)
                            .clickable { onLogoutClick() },
                        contentAlignment = Alignment.Center
                    ) {
                        val initial = (dashboardData.studentName ?: "S").take(1).uppercase()
                        Text(
                            text = initial,
                            color = Color.White,
                            fontWeight = FontWeight.Bold,
                            fontSize = 16.sp
                        )
                    }
                },
                colors = TopAppBarDefaults.topAppBarColors(
                    containerColor = Color.White
                )
            )
        },
        bottomBar = {
            DashboardBottomNavigation(
                selectedTab = selectedTab,
                pendingTasks = dashboardData.assignmentsPending,
                onTabSelected = onTabSelected
            )
        }
    ) { innerPadding ->
        Box(
            modifier = Modifier
                .fillMaxSize()
                .padding(innerPadding)
                .background(Color(0xFFF1F3F8))
        ) {
            if (isLoading) {
                Box(
                    modifier = Modifier.fillMaxSize(),
                    contentAlignment = Alignment.Center
                ) {
                    CircularProgressIndicator(color = ProfessionalGreen)
                }
            } else {
                when (selectedTab) {
                    1 -> {
                        MyCoursesScreen(
                            studentId = studentId,
                            studentName = dashboardData.studentName ?: "Student",
                            showOnlyEnrolled = showOnlyEnrolledCourses,
                            onCourseClick = onCourseClick
                        )
                    }
                    2 -> {
                        AssignmentsScreen(
                            studentId = studentId,
                            studentName = dashboardData.studentName ?: "Student",
                            onAssignmentClick = onAssignmentClick
                        )
                    }
                    3 -> {
                        AttendanceScreen(
                            studentId = studentId,
                            studentName = dashboardData.studentName ?: "Student"
                        )
                    }
                    4 -> {
                        ProfileScreen(
                            studentId = studentId,
                            studentName = dashboardData.studentName ?: "Student",
                            onLogoutClick = onLogoutClick,
                            onCertificatesClick = onCertificatesClick
                        )
                    }
                    5 -> {
                        MyCoursesScreen(
                            studentId = studentId,
                            studentName = dashboardData.studentName ?: "Student",
                            showOnlyEnrolled = true,
                            onCourseClick = onCourseClick
                        )
                    }
                    else -> {
                        Column(
                            modifier = Modifier
                                .fillMaxSize()
                                .verticalScroll(rememberScrollState())
                        ) {
                            Column(
                                modifier = Modifier
                                    .fillMaxWidth()
                                    .padding(horizontal = 16.dp),
                                verticalArrangement = Arrangement.spacedBy(20.dp)
                            ) {
                            Spacer(modifier = Modifier.height(8.dp))

                            // 1. WELCOME STRIP BANNER
                            WelcomeStripBanner(
                                studentName = dashboardData.studentName ?: "Student",
                                pendingTasks = dashboardData.assignmentsPending
                            )

                            // 2. QUICK ACCESS 4-COLUMN ROW (EdTech Style)
                            QuickAccessGrid(
                                onTabSelected = { tab ->
                                    if (tab == 1) onOpenMyCourses() else onTabSelected(tab)
                                },
                                onCertificatesClick = onCertificatesClick
                            )

                            // 3. NEXT CLASS BANNER (if available)
                            if (dashboardData.nextClass != null) {
                                NextClassBanner(
                                    nextClass = dashboardData.nextClass,
                                    onJoinClick = onJoinMeetingClick
                                )
                            }

                            // 4. CLASS SCHEDULE TABLE
                            ClassScheduleSection(
                                schedules = dashboardData.weeklySchedules,
                                onJoinClick = onJoinMeetingClick
                            )

                            // 5. MY COURSES GRID
                            MyCoursesSection(courses = dashboardData.courses, onCourseClick = onCourseClick)

                            // 6. LATEST OPPORTUNITIES / JOBS
                            if (dashboardData.jobs.isNotEmpty()) {
                                JobsSection(jobs = dashboardData.jobs)
                            }
                            // 6b. AI STUDY ASSISTANT & CONTENT LIBRARY
                            AiAssistantAndLibrarySection(onTabSelected = onTabSelected)
                            }

                            Spacer(modifier = Modifier.height(20.dp))

                            // 7. FULL-WIDTH SPEAK TO OUR EXPERTS CTA BANNER (Flush above Bottom Nav)
                            SpeakToExpertsBanner()
                        }
                    }
                }
            }
        }
    }
}

/**
 * Welcome Strip Banner
 */
@Composable
fun WelcomeStripBanner(
    studentName: String,
    pendingTasks: Int
) {
    val firstName = studentName.split(" ").firstOrNull() ?: studentName
    Card(
        shape = RoundedCornerShape(16.dp),
        elevation = CardDefaults.cardElevation(defaultElevation = 3.dp),
        modifier = Modifier.fillMaxWidth()
    ) {
        Box(
            modifier = Modifier
                .fillMaxWidth()
                .background(
                    brush = Brush.linearGradient(
                        colors = listOf(
                            Color(0xFF1E1B4B),
                            Color(0xFF4338CA),
                            Color(0xFF7C3AED)
                        )
                    )
                )
                .padding(16.dp)
        ) {
            Column(modifier = Modifier.fillMaxWidth()) {
                Surface(
                    shape = RoundedCornerShape(50),
                    color = Color(0xFFFACC15),
                    border = BorderStroke(1.dp, Color(0xFFFDE047))
                ) {
                    Text(
                        text = "IONOXE LEARNING PORTAL",
                        fontSize = 9.5.sp,
                        fontWeight = FontWeight.Bold,
                        letterSpacing = 0.8.sp,
                        color = Color(0xFF0F172A),
                        modifier = Modifier.padding(horizontal = 9.dp, vertical = 3.dp)
                    )
                }

                Spacer(modifier = Modifier.height(10.dp))

                Text(
                    text = "Welcome back, $firstName",
                    fontSize = 19.sp,
                    fontWeight = FontWeight.Bold,
                    color = Color.White
                )

                Spacer(modifier = Modifier.height(2.dp))

                Text(
                    text = "Track your live classes, courses, and assessments.",
                    fontSize = 12.sp,
                    color = Color.White.copy(alpha = 0.82f)
                )

                Spacer(modifier = Modifier.height(12.dp))

                Surface(
                    shape = RoundedCornerShape(10.dp),
                    color = Color.White.copy(alpha = 0.12f),
                    border = BorderStroke(1.dp, Color.White.copy(alpha = 0.20f))
                ) {
                    Row(
                        modifier = Modifier
                            .fillMaxWidth()
                            .padding(horizontal = 12.dp, vertical = 8.dp),
                        verticalAlignment = Alignment.CenterVertically
                    ) {
                        Icon(
                            imageVector = Icons.AutoMirrored.Filled.Assignment,
                            contentDescription = null,
                            tint = Color(0xFF4ADE80),
                            modifier = Modifier.size(16.dp)
                        )
                        Spacer(modifier = Modifier.width(8.dp))
                        Text(
                            text = if (pendingTasks > 0) {
                                "$pendingTasks pending task(s) awaiting submission"
                            } else {
                                "All caught up! No pending tasks right now."
                            },
                            fontSize = 12.sp,
                            fontWeight = FontWeight.SemiBold,
                            color = Color.White
                        )
                    }
                }
            }
        }
    }
}

/**
 * Stats Summary Row with Multi-Color Accents (Green, Violet, Cyan)
 */
@Composable
fun StatsSummaryRow(
    enrolled: Int,
    quizzes: Int,
    pending: Int
) {
    Row(
        modifier = Modifier.fillMaxWidth(),
        horizontalArrangement = Arrangement.spacedBy(10.dp)
    ) {
        StatCard(
            modifier = Modifier.weight(1f),
            title = "Enrolled",
            value = enrolled.toString(),
            icon = Icons.Default.Book,
            accentColor = BrandGreen,
            bgColor = BrandGreenBg
        )

        StatCard(
            modifier = Modifier.weight(1f),
            title = "Quizzes",
            value = quizzes.toString(),
            icon = Icons.AutoMirrored.Filled.Help,
            accentColor = AccentPurple,
            bgColor = PurpleBg
        )

        StatCard(
            modifier = Modifier.weight(1f),
            title = "Pending",
            value = pending.toString(),
            icon = Icons.AutoMirrored.Filled.Assignment,
            accentColor = AccentCyan,
            bgColor = CyanBg
        )
    }
}

@Composable
fun QuickAccessGrid(
    onTabSelected: (Int) -> Unit,
    onCertificatesClick: () -> Unit = {}
) {
    Column(modifier = Modifier.fillMaxWidth()) {
        Text(
            text = "Quick Access",
            fontSize = 16.sp,
            fontWeight = FontWeight.Bold,
            color = NavyDark,
            modifier = Modifier.padding(bottom = 10.dp)
        )

        Row(
            modifier = Modifier.fillMaxWidth(),
            horizontalArrangement = Arrangement.spacedBy(8.dp)
        ) {
            QuickAccessTile(
                modifier = Modifier.weight(1f),
                title = "My Courses",
                icon = Icons.AutoMirrored.Filled.MenuBook,
                accentColor = Color(0xFF2563EB),
                bgColor = Color(0xFFEFF6FF),
                borderColor = Color(0xFFBFDBFE),
                onClick = { onTabSelected(1) }
            )
            QuickAccessTile(
                modifier = Modifier.weight(1f),
                title = "Assignments",
                icon = Icons.AutoMirrored.Filled.Assignment,
                accentColor = Color(0xFF7C3AED),
                bgColor = Color(0xFFF5F3FF),
                borderColor = Color(0xFFDDD6FE),
                onClick = { onTabSelected(2) }
            )
            QuickAccessTile(
                modifier = Modifier.weight(1f),
                title = "Attendance",
                icon = Icons.Default.CalendarMonth,
                accentColor = Color(0xFF0D9488),
                bgColor = Color(0xFFF0FDFA),
                borderColor = Color(0xFF99F6E4),
                onClick = { onTabSelected(3) }
            )
            QuickAccessTile(
                modifier = Modifier.weight(1f),
                title = "Certificates",
                icon = Icons.Default.Book,
                accentColor = Color(0xFFEA580C),
                bgColor = Color(0xFFFFF7ED),
                borderColor = Color(0xFFFED7AA),
                onClick = onCertificatesClick
            )
        }
    }
}

@Composable
fun QuickAccessTile(
    modifier: Modifier = Modifier,
    title: String,
    icon: ImageVector,
    accentColor: Color,
    bgColor: Color,
    borderColor: Color = Color(0xFFE2E8F0),
    onClick: () -> Unit
) {
    Card(
        shape = RoundedCornerShape(14.dp),
        colors = CardDefaults.cardColors(containerColor = Color.White),
        border = BorderStroke(1.dp, borderColor),
        elevation = CardDefaults.cardElevation(defaultElevation = 1.dp),
        modifier = modifier.clickable(onClick = onClick)
    ) {
        Column(
            modifier = Modifier
                .fillMaxWidth()
                .padding(horizontal = 4.dp, vertical = 12.dp),
            horizontalAlignment = Alignment.CenterHorizontally
        ) {
            Box(
                modifier = Modifier
                    .size(38.dp)
                    .clip(RoundedCornerShape(10.dp))
                    .background(bgColor),
                contentAlignment = Alignment.Center
            ) {
                Icon(
                    imageVector = icon,
                    contentDescription = title,
                    tint = accentColor,
                    modifier = Modifier.size(20.dp)
                )
            }
            Spacer(modifier = Modifier.height(6.dp))
            Text(
                text = title,
                fontSize = 11.sp,
                fontWeight = FontWeight.SemiBold,
                color = NavyDark,
                maxLines = 1,
                overflow = TextOverflow.Ellipsis
            )
        }
    }
}

@Composable
fun StatCard(
    modifier: Modifier = Modifier,
    title: String,
    value: String,
    icon: ImageVector,
    accentColor: Color,
    bgColor: Color
) {
    Card(
        modifier = modifier,
        shape = RoundedCornerShape(12.dp),
        colors = CardDefaults.cardColors(containerColor = Color.White),
        elevation = CardDefaults.cardElevation(defaultElevation = 1.dp)
    ) {
        Column(
            modifier = Modifier.padding(14.dp),
            horizontalAlignment = Alignment.Start
        ) {
            Box(
                modifier = Modifier
                    .size(36.dp)
                    .clip(RoundedCornerShape(8.dp))
                    .background(bgColor),
                contentAlignment = Alignment.Center
            ) {
                Icon(
                    imageVector = icon,
                    contentDescription = title,
                    tint = accentColor,
                    modifier = Modifier.size(20.dp)
                )
            }

            Spacer(modifier = Modifier.height(10.dp))

            Text(
                text = value,
                fontSize = 22.sp,
                fontWeight = FontWeight.Bold,
                color = NavyDark
            )

            Text(
                text = title,
                fontSize = 11.sp,
                color = Color(0xFF64748B)
            )
        }
    }
}

/**
 * Next Class Banner (Slate Navy Card with Emerald Live Badge & Green CTA Button)
 */
@Composable
fun NextClassBanner(
    nextClass: NextClass,
    onJoinClick: (String?) -> Unit
) {
    Card(
        shape = RoundedCornerShape(14.dp),
        colors = CardDefaults.cardColors(containerColor = NavyDark),
        elevation = CardDefaults.cardElevation(defaultElevation = 4.dp),
        modifier = Modifier.fillMaxWidth()
    ) {
        Column(
            modifier = Modifier.padding(20.dp)
        ) {
            Row(
                modifier = Modifier.fillMaxWidth(),
                horizontalArrangement = Arrangement.SpaceBetween,
                verticalAlignment = Alignment.CenterVertically
            ) {
                Surface(
                    shape = RoundedCornerShape(100.dp),
                    color = Color(0xFF22C55E).copy(alpha = 0.2f)
                ) {
                    Text(
                        text = "LIVE NOW",
                        color = Color(0xFF4ADE80),
                        fontSize = 10.sp,
                        fontWeight = FontWeight.Bold,
                        modifier = Modifier.padding(horizontal = 10.dp, vertical = 4.dp)
                    )
                }

                Text(
                    text = "${nextClass.startDate ?: "Today"} ${nextClass.startTime ?: ""}",
                    color = Color(0xFF94A3B8),
                    fontSize = 12.sp
                )
            }

            Spacer(modifier = Modifier.height(12.dp))

            Text(
                text = nextClass.courseTitle ?: "Upcoming Class",
                fontSize = 18.sp,
                fontWeight = FontWeight.Bold,
                color = Color.White
            )

            if (!nextClass.trainerName.isNullOrBlank()) {
                Spacer(modifier = Modifier.height(4.dp))
                Text(
                    text = "Trainer: ${nextClass.trainerName}",
                    fontSize = 13.sp,
                    color = Color(0xFFCBD5E1)
                )
            }

            Spacer(modifier = Modifier.height(16.dp))

            Button(
                onClick = { onJoinClick(nextClass.meetingLink) },
                colors = ButtonDefaults.buttonColors(containerColor = BrandGreen),
                shape = RoundedCornerShape(10.dp),
                modifier = Modifier.fillMaxWidth()
            ) {
                Icon(
                    imageVector = Icons.Default.Videocam,
                    contentDescription = "Video",
                    tint = Color.White,
                    modifier = Modifier.size(18.dp)
                )
                Spacer(modifier = Modifier.width(8.dp))
                Text(
                    text = "JOIN CLASS",
                    fontWeight = FontWeight.Bold,
                    fontSize = 14.sp,
                    color = Color.White
                )
            }
        }
    }
}

/**
 * Class Schedule Section
 */
@Composable
fun ClassScheduleSection(
    schedules: List<ScheduleItem>,
    onJoinClick: (String?) -> Unit
) {
    Column {
        Text(
            text = "Class Schedule",
            fontSize = 17.sp,
            fontWeight = FontWeight.Bold,
            color = NavyDark
        )

        Spacer(modifier = Modifier.height(10.dp))

        if (schedules.isEmpty()) {
            Card(
                shape = RoundedCornerShape(12.dp),
                colors = CardDefaults.cardColors(containerColor = Color.White),
                modifier = Modifier.fillMaxWidth()
            ) {
                Text(
                    text = "No classes scheduled for today.",
                    fontSize = 13.sp,
                    color = Color(0xFF64748B),
                    modifier = Modifier.padding(16.dp)
                )
            }
        } else {
            Column(verticalArrangement = Arrangement.spacedBy(10.dp)) {
                schedules.forEach { item ->
                    ScheduleCardItem(item = item, onJoinClick = onJoinClick)
                }
            }
        }
    }
}

@Composable
fun ScheduleCardItem(
    item: ScheduleItem,
    onJoinClick: (String?) -> Unit
) {
    Card(
        shape = RoundedCornerShape(12.dp),
        colors = CardDefaults.cardColors(containerColor = Color.White),
        elevation = CardDefaults.cardElevation(defaultElevation = 1.dp),
        modifier = Modifier.fillMaxWidth()
    ) {
        Row(
            modifier = Modifier
                .fillMaxWidth()
                .padding(16.dp),
            horizontalArrangement = Arrangement.SpaceBetween,
            verticalAlignment = Alignment.CenterVertically
        ) {
            Column(modifier = Modifier.weight(1f)) {
                Text(
                    text = item.courseTitle ?: "Session",
                    fontSize = 15.sp,
                    fontWeight = FontWeight.Bold,
                    color = NavyDark
                )

                Spacer(modifier = Modifier.height(2.dp))

                Text(
                    text = "${item.startDate ?: ""} • ${item.startTime ?: ""}",
                    fontSize = 12.sp,
                    color = Color(0xFF64748B)
                )
            }

            if (!item.meetingLink.isNullOrBlank()) {
                Button(
                    onClick = { onJoinClick(item.meetingLink) },
                    colors = ButtonDefaults.buttonColors(containerColor = BrandGreen),
                    shape = RoundedCornerShape(8.dp)
                ) {
                    Text("JOIN", fontSize = 12.sp, fontWeight = FontWeight.Bold, color = Color.White)
                }
            }
        }
    }
}

/**
 * My Courses Grid Section
 */
@Composable
fun MyCoursesSection(
    courses: List<CourseItem>,
    onCourseClick: (Int) -> Unit = {}
) {
    Column {
        Row(
            modifier = Modifier.fillMaxWidth(),
            horizontalArrangement = Arrangement.SpaceBetween,
            verticalAlignment = Alignment.CenterVertically
        ) {
            Text(
                text = "My Courses",
                fontSize = 17.sp,
                fontWeight = FontWeight.Bold,
                color = NavyDark
            )

            Text(
                text = "${courses.size} Enrolled",
                fontSize = 12.sp,
                fontWeight = FontWeight.SemiBold,
                color = BrandGreen
            )
        }

        Spacer(modifier = Modifier.height(10.dp))

        if (courses.isEmpty()) {
            Card(
                shape = RoundedCornerShape(12.dp),
                colors = CardDefaults.cardColors(containerColor = Color.White),
                modifier = Modifier.fillMaxWidth()
            ) {
                Text(
                    text = "No enrolled courses yet.",
                    fontSize = 13.sp,
                    color = Color(0xFF64748B),
                    modifier = Modifier.padding(16.dp)
                )
            }
        } else {
            Column(verticalArrangement = Arrangement.spacedBy(12.dp)) {
                courses.forEach { course ->
                    CourseCardItem(course = course, onClick = { onCourseClick(course.id) })
                }
            }
        }
    }
}

@Composable
fun CourseCardItem(
    course: CourseItem,
    onClick: () -> Unit = {}
) {
    Card(
        shape = RoundedCornerShape(12.dp),
        colors = CardDefaults.cardColors(containerColor = Color.White),
        elevation = CardDefaults.cardElevation(defaultElevation = 1.dp),
        modifier = Modifier
            .fillMaxWidth()
            .clickable { onClick() }
    ) {
        Row(
            modifier = Modifier
                .fillMaxWidth()
                .padding(16.dp),
            verticalAlignment = Alignment.CenterVertically
        ) {
            Box(
                modifier = Modifier
                    .size(48.dp)
                    .clip(RoundedCornerShape(10.dp))
                    .background(BrandGreenBg),
                contentAlignment = Alignment.Center
            ) {
                Icon(
                    imageVector = Icons.AutoMirrored.Filled.MenuBook,
                    contentDescription = null,
                    tint = BrandGreen,
                    modifier = Modifier.size(24.dp)
                )
            }

            Spacer(modifier = Modifier.width(14.dp))

            Column(modifier = Modifier.weight(1f)) {
                Text(
                    text = course.title ?: "Course",
                    fontSize = 15.sp,
                    fontWeight = FontWeight.Bold,
                    color = NavyDark,
                    maxLines = 1,
                    overflow = TextOverflow.Ellipsis
                )

                Spacer(modifier = Modifier.height(2.dp))

                Text(
                    text = course.description ?: "Active course",
                    fontSize = 12.sp,
                    color = Color(0xFF64748B),
                    maxLines = 1,
                    overflow = TextOverflow.Ellipsis
                )
            }

            Icon(
                imageVector = Icons.AutoMirrored.Filled.ArrowForward,
                contentDescription = "Open",
                tint = Color(0xFF94A3B8),
                modifier = Modifier.size(18.dp)
            )
        }
    }
}

/**
 * Latest Jobs Section
 */
@Composable
fun JobsSection(jobs: List<JobItem>) {
    Column {
        Text(
            text = "Career Opportunities",
            fontSize = 17.sp,
            fontWeight = FontWeight.Bold,
            color = NavyDark
        )

        Spacer(modifier = Modifier.height(10.dp))

        Column(verticalArrangement = Arrangement.spacedBy(10.dp)) {
            jobs.forEach { job ->
                JobCardItem(job = job)
            }
        }
    }
}

@Composable
fun JobCardItem(job: JobItem) {
    Card(
        shape = RoundedCornerShape(12.dp),
        colors = CardDefaults.cardColors(containerColor = Color.White),
        elevation = CardDefaults.cardElevation(defaultElevation = 1.dp),
        modifier = Modifier.fillMaxWidth()
    ) {
        Column(
            modifier = Modifier.padding(16.dp)
        ) {
            Row(
                modifier = Modifier.fillMaxWidth(),
                horizontalArrangement = Arrangement.SpaceBetween,
                verticalAlignment = Alignment.CenterVertically
            ) {
                Text(
                    text = job.title ?: "Opportunity",
                    fontSize = 15.sp,
                    fontWeight = FontWeight.Bold,
                    color = NavyDark
                )

                Surface(
                    shape = RoundedCornerShape(100.dp),
                    color = Color(0xFFEFF6FF)
                ) {
                    Text(
                        text = job.location ?: "Remote",
                        fontSize = 10.sp,
                        fontWeight = FontWeight.Bold,
                        color = Color(0xFF2563EB),
                        modifier = Modifier.padding(horizontal = 8.dp, vertical = 2.dp)
                    )
                }
            }

            Spacer(modifier = Modifier.height(4.dp))

            Text(
                text = job.company ?: "Ionoxe Partner",
                fontSize = 13.sp,
                fontWeight = FontWeight.Medium,
                color = ProfessionalGreen
            )

            if (!job.description.isNullOrBlank()) {
                Spacer(modifier = Modifier.height(6.dp))
                Text(
                    text = job.description,
                    fontSize = 12.sp,
                    color = Color(0xFF64748B),
                    maxLines = 2,
                    overflow = TextOverflow.Ellipsis
                )
            }
        }
    }
}

@Composable
fun AiAssistantAndLibrarySection(onTabSelected: (Int) -> Unit) {
    Column(
        modifier = Modifier.fillMaxWidth(),
        verticalArrangement = Arrangement.spacedBy(16.dp)
    ) {
        // AI Study Assistant Card
        Card(
            shape = RoundedCornerShape(20.dp),
            elevation = CardDefaults.cardElevation(defaultElevation = 1.dp),
            modifier = Modifier.fillMaxWidth()
        ) {
            Box(
                modifier = Modifier
                    .fillMaxWidth()
                    .background(
                        brush = Brush.linearGradient(
                            colors = listOf(
                                Color(0xFFFFF1EB),
                                Color(0xFFF3E8FF)
                            )
                        )
                    )
                    .padding(18.dp)
            ) {
                Column(
                    modifier = Modifier.fillMaxWidth(),
                    horizontalAlignment = Alignment.CenterHorizontally
                ) {
                    Text(
                        text = "Hey! I'm Ionoxe AI",
                        fontSize = 18.sp,
                        fontWeight = FontWeight.Bold,
                        color = NavyDark
                    )
                    Spacer(modifier = Modifier.height(4.dp))
                    Text(
                        text = "how can I help you study?",
                        fontSize = 13.sp,
                        color = Color(0xFF64748B)
                    )
                    Spacer(modifier = Modifier.height(14.dp))

                    Row(
                        modifier = Modifier.fillMaxWidth(),
                        horizontalArrangement = Arrangement.spacedBy(8.dp)
                    ) {
                        AiPromptChip(
                            text = "Clear My Backlog",
                            modifier = Modifier.weight(1f),
                            onClick = { onTabSelected(1) }
                        )
                        AiPromptChip(
                            text = "Make My Study Plan",
                            modifier = Modifier.weight(1f),
                            onClick = { onTabSelected(1) }
                        )
                    }

                    Spacer(modifier = Modifier.height(8.dp))

                    Row(
                        modifier = Modifier.fillMaxWidth(),
                        horizontalArrangement = Arrangement.spacedBy(8.dp)
                    ) {
                        AiPromptChip(
                            text = "Learn a Topic",
                            modifier = Modifier.weight(1f),
                            onClick = { onTabSelected(1) }
                        )
                        AiPromptChip(
                            text = "Practice PYQ's",
                            modifier = Modifier.weight(1f),
                            onClick = { onTabSelected(2) }
                        )
                    }
                }
            }
        }

        // Content Library Section
        Column(modifier = Modifier.fillMaxWidth()) {
            Row(
                verticalAlignment = Alignment.CenterVertically,
                modifier = Modifier.padding(bottom = 10.dp)
            ) {
                Text(
                    text = "Content Library",
                    fontSize = 16.sp,
                    fontWeight = FontWeight.Bold,
                    color = NavyDark
                )
                Spacer(modifier = Modifier.width(8.dp))
                Surface(
                    shape = RoundedCornerShape(6.dp),
                    color = AccentPurple
                ) {
                    Text(
                        text = "Free",
                        fontSize = 10.sp,
                        fontWeight = FontWeight.Bold,
                        color = Color.White,
                        modifier = Modifier.padding(horizontal = 7.dp, vertical = 2.dp)
                    )
                }
            }

            Row(
                modifier = Modifier.fillMaxWidth(),
                horizontalArrangement = Arrangement.spacedBy(8.dp)
            ) {
                ContentLibraryCard(
                    modifier = Modifier.weight(1f),
                    title = "Free\nClasses",
                    icon = Icons.Default.Videocam,
                    tint = Color(0xFFEA580C),
                    onClick = { onTabSelected(1) }
                )
                ContentLibraryCard(
                    modifier = Modifier.weight(1f),
                    title = "Concept\nVideos",
                    icon = Icons.AutoMirrored.Filled.MenuBook,
                    tint = AccentPurple,
                    onClick = { onTabSelected(1) }
                )
                ContentLibraryCard(
                    modifier = Modifier.weight(1f),
                    title = "Quizzes &\nTests",
                    icon = Icons.AutoMirrored.Filled.Help,
                    tint = BrandGreen,
                    onClick = { onTabSelected(2) }
                )
                ContentLibraryCard(
                    modifier = Modifier.weight(1f),
                    title = "Study\nMaterial",
                    icon = Icons.AutoMirrored.Filled.Assignment,
                    tint = AccentCyan,
                    onClick = { onTabSelected(1) }
                )
            }
        }
    }
}

@Composable
fun AiPromptChip(
    text: String,
    modifier: Modifier = Modifier,
    onClick: () -> Unit
) {
    Surface(
        shape = RoundedCornerShape(50),
        color = Color.White,
        border = BorderStroke(1.dp, Color(0xFFE2E8F0)),
        shadowElevation = 1.dp,
        modifier = modifier.clickable(onClick = onClick)
    ) {
        Text(
            text = text,
            fontSize = 11.5.sp,
            fontWeight = FontWeight.Medium,
            color = NavyDark,
            maxLines = 1,
            overflow = TextOverflow.Ellipsis,
            textAlign = androidx.compose.ui.text.style.TextAlign.Center,
            modifier = Modifier.padding(horizontal = 10.dp, vertical = 8.dp)
        )
    }
}

@Composable
fun ContentLibraryCard(
    modifier: Modifier = Modifier,
    title: String,
    icon: ImageVector,
    tint: Color,
    onClick: () -> Unit
) {
    Card(
        shape = RoundedCornerShape(12.dp),
        colors = CardDefaults.cardColors(containerColor = Color.White),
        border = BorderStroke(1.dp, Color(0xFFE2E8F0)),
        elevation = CardDefaults.cardElevation(defaultElevation = 1.dp),
        modifier = modifier.clickable(onClick = onClick)
    ) {
        Column(
            modifier = Modifier
                .fillMaxWidth()
                .padding(horizontal = 6.dp, vertical = 12.dp),
            horizontalAlignment = Alignment.CenterHorizontally
        ) {
            Icon(
                imageVector = icon,
                contentDescription = title,
                tint = tint,
                modifier = Modifier.size(22.dp)
            )
            Spacer(modifier = Modifier.height(6.dp))
            Text(
                text = title,
                fontSize = 11.sp,
                fontWeight = FontWeight.SemiBold,
                color = NavyDark,
                lineHeight = 14.sp,
                textAlign = androidx.compose.ui.text.style.TextAlign.Center
            )
        }
    }
}

@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun SpeakToExpertsBanner() {
    var showDemoForm by remember { mutableStateOf(false) }
    var availableCourses by remember { mutableStateOf<List<String>>(emptyList()) }
    var demoCourse by remember { mutableStateOf("") }
    var courseDropdownExpanded by remember { mutableStateOf(false) }
    var selectedTimeSlot by remember { mutableStateOf("Morning (9 AM - 12 PM)") }
    var demoNotes by remember { mutableStateOf("") }
    var demoSubmitted by remember { mutableStateOf(false) }

    LaunchedEffect(showDemoForm) {
        if (showDemoForm && availableCourses.isEmpty()) {
            try {
                val res = ApiClient.apiService.getMyCourses(0, all = 1)
                val titles = res.body()?.courses?.mapNotNull { it.title?.takeIf { t -> t.isNotBlank() } }.orEmpty()
                availableCourses = if (titles.isNotEmpty()) titles else listOf(
                    "Artificial Intelligence & Machine Learning",
                    "Full Stack Web Development",
                    "Data Science & Analytics"
                )
            } catch (_: Exception) {
                availableCourses = listOf(
                    "Artificial Intelligence & Machine Learning",
                    "Full Stack Web Development",
                    "Data Science & Analytics"
                )
            }
            if (demoCourse.isBlank() && availableCourses.isNotEmpty()) {
                demoCourse = availableCourses.first()
            }
        }
    }

    if (showDemoForm) {
        androidx.compose.ui.window.Dialog(
            onDismissRequest = { showDemoForm = false },
            properties = androidx.compose.ui.window.DialogProperties(
                usePlatformDefaultWidth = false,
                dismissOnBackPress = true,
                dismissOnClickOutside = false
            )
        ) {
            Surface(
                modifier = Modifier.fillMaxSize(),
                color = Color(0xFFF8FAFC)
            ) {
                Column(modifier = Modifier.fillMaxSize()) {
                    // Top Bar
                    Surface(
                        color = Color.White,
                        shadowElevation = 2.dp,
                        modifier = Modifier.fillMaxWidth()
                    ) {
                        Row(
                            modifier = Modifier
                                .fillMaxWidth()
                                .padding(horizontal = 12.dp, vertical = 14.dp),
                            verticalAlignment = Alignment.CenterVertically
                        ) {
                            IconButton(onClick = { showDemoForm = false }) {
                                Icon(
                                    imageVector = Icons.AutoMirrored.Filled.ArrowForward,
                                    contentDescription = "Back",
                                    tint = NavyDark
                                )
                            }
                            Spacer(modifier = Modifier.width(4.dp))
                            Text(
                                text = "Book a Free Demo",
                                fontSize = 18.sp,
                                fontWeight = FontWeight.Bold,
                                color = NavyDark
                            )
                        }
                    }

                    Column(
                        modifier = Modifier
                            .fillMaxSize()
                            .verticalScroll(rememberScrollState())
                            .padding(20.dp),
                        verticalArrangement = Arrangement.spacedBy(16.dp)
                    ) {
                        if (demoSubmitted) {
                            Card(
                                shape = RoundedCornerShape(16.dp),
                                colors = CardDefaults.cardColors(containerColor = Color.White),
                                border = BorderStroke(1.dp, Color(0xFFBBF7D0)),
                                modifier = Modifier.fillMaxWidth()
                            ) {
                                Column(
                                    modifier = Modifier.padding(24.dp),
                                    horizontalAlignment = Alignment.CenterHorizontally
                                ) {
                                    Text(
                                        text = "Demo Request Confirmed!",
                                        fontSize = 19.sp,
                                        fontWeight = FontWeight.Bold,
                                        color = BrandGreen
                                    )
                                    Spacer(modifier = Modifier.height(8.dp))
                                    Text(
                                        text = "Our academic counsellor will call you during $selectedTimeSlot regarding ${demoCourse.ifBlank { "your selected course" }}.",
                                        fontSize = 14.sp,
                                        color = Color(0xFF475569),
                                        textAlign = androidx.compose.ui.text.style.TextAlign.Center
                                    )
                                    Spacer(modifier = Modifier.height(20.dp))
                                    Button(
                                        onClick = {
                                            demoSubmitted = false
                                            showDemoForm = false
                                        },
                                        colors = ButtonDefaults.buttonColors(containerColor = BrandGreen),
                                        shape = RoundedCornerShape(12.dp),
                                        modifier = Modifier.fillMaxWidth().height(48.dp)
                                    ) {
                                        Text("Done", color = Color.White, fontWeight = FontWeight.SemiBold)
                                    }
                                }
                            }
                        } else {
                            Text(
                                text = "Schedule a 1-on-1 Counselling Call",
                                fontSize = 17.sp,
                                fontWeight = FontWeight.Bold,
                                color = NavyDark
                            )
                            Text(
                                text = "Select the course you're interested in and your preferred time to call.",
                                fontSize = 13.sp,
                                color = Color(0xFF64748B)
                            )

                            androidx.compose.material3.ExposedDropdownMenuBox(
                                expanded = courseDropdownExpanded,
                                onExpandedChange = { courseDropdownExpanded = !courseDropdownExpanded },
                                modifier = Modifier.fillMaxWidth()
                            ) {
                                androidx.compose.material3.OutlinedTextField(
                                    value = demoCourse,
                                    onValueChange = {},
                                    readOnly = true,
                                    label = { Text("Select Course / Program") },
                                    trailingIcon = {
                                        androidx.compose.material3.ExposedDropdownMenuDefaults.TrailingIcon(
                                            expanded = courseDropdownExpanded
                                        )
                                    },
                                    modifier = Modifier
                                        .menuAnchor()
                                        .fillMaxWidth()
                                )
                                ExposedDropdownMenu(
                                    expanded = courseDropdownExpanded,
                                    onDismissRequest = { courseDropdownExpanded = false }
                                ) {
                                    availableCourses.forEach { courseTitle ->
                                        androidx.compose.material3.DropdownMenuItem(
                                            text = { Text(courseTitle) },
                                            onClick = {
                                                demoCourse = courseTitle
                                                courseDropdownExpanded = false
                                            }
                                        )
                                    }
                                }
                            }

                            Text(
                                text = "Preferred Time to Call",
                                fontSize = 14.sp,
                                fontWeight = FontWeight.SemiBold,
                                color = NavyDark
                            )

                            val timeSlots = listOf(
                                "Morning (9 AM - 12 PM)",
                                "Afternoon (12 PM - 4 PM)",
                                "Evening (4 PM - 8 PM)"
                            )
                            timeSlots.forEach { slot ->
                                val isSelected = selectedTimeSlot == slot
                                Surface(
                                    shape = RoundedCornerShape(12.dp),
                                    color = if (isSelected) Color(0xFFFFF7ED) else Color.White,
                                    border = BorderStroke(
                                        1.dp,
                                        if (isSelected) Color(0xFFF97316) else Color(0xFFE2E8F0)
                                    ),
                                    modifier = Modifier
                                        .fillMaxWidth()
                                        .clickable { selectedTimeSlot = slot }
                                ) {
                                    Text(
                                        text = slot,
                                        fontSize = 13.5.sp,
                                        fontWeight = if (isSelected) FontWeight.SemiBold else FontWeight.Normal,
                                        color = if (isSelected) Color(0xFFEA580C) else NavyDark,
                                        modifier = Modifier.padding(horizontal = 16.dp, vertical = 14.dp)
                                    )
                                }
                            }

                            androidx.compose.material3.OutlinedTextField(
                                value = demoNotes,
                                onValueChange = { demoNotes = it },
                                label = { Text("Questions or Notes (Optional)") },
                                minLines = 3,
                                modifier = Modifier.fillMaxWidth()
                            )

                            Spacer(modifier = Modifier.height(8.dp))

                            Button(
                                onClick = {
                                    if (demoCourse.isNotBlank()) {
                                        demoSubmitted = true
                                    }
                                },
                                colors = ButtonDefaults.buttonColors(containerColor = Color(0xFFF97316)),
                                shape = RoundedCornerShape(12.dp),
                                modifier = Modifier
                                    .fillMaxWidth()
                                    .height(50.dp)
                            ) {
                                Text(
                                    text = "Submit Demo Request",
                                    fontSize = 15.sp,
                                    fontWeight = FontWeight.Bold,
                                    color = Color.White
                                )
                            }
                        }
                    }
                }
            }
        }
    }

    Card(
        shape = RoundedCornerShape(topStart = 24.dp, topEnd = 24.dp, bottomStart = 0.dp, bottomEnd = 0.dp),
        elevation = CardDefaults.cardElevation(defaultElevation = 0.dp),
        modifier = Modifier.fillMaxWidth()
    ) {
        Box(
            modifier = Modifier
                .fillMaxWidth()
                .background(
                    brush = Brush.verticalGradient(
                        colors = listOf(
                            Color(0xFFEA580C),
                            Color(0xFFF97316)
                        )
                    )
                )
                .padding(start = 20.dp, end = 20.dp, top = 26.dp, bottom = 0.dp)
        ) {
            Column(
                modifier = Modifier.fillMaxWidth(),
                horizontalAlignment = Alignment.CenterHorizontally
            ) {
                Text(
                    text = "Speak to our experts",
                    fontSize = 21.sp,
                    fontWeight = FontWeight.Bold,
                    color = Color.White,
                    textAlign = androidx.compose.ui.text.style.TextAlign.Center
                )

                Spacer(modifier = Modifier.height(6.dp))

                Text(
                    text = "Want more details about Ionoxe's courses? Book a free counselling session with our mentors.",
                    fontSize = 13.sp,
                    color = Color.White.copy(alpha = 0.92f),
                    lineHeight = 18.sp,
                    textAlign = androidx.compose.ui.text.style.TextAlign.Center
                )

                Spacer(modifier = Modifier.height(18.dp))

                Button(
                    onClick = { showDemoForm = true },
                    colors = ButtonDefaults.buttonColors(containerColor = Color(0xFF0F172A)),
                    shape = RoundedCornerShape(12.dp),
                    modifier = Modifier
                        .fillMaxWidth()
                        .height(48.dp)
                ) {
                    Text(
                        text = "Book a free demo",
                        fontSize = 14.sp,
                        fontWeight = FontWeight.SemiBold,
                        color = Color.White
                    )
                    Spacer(modifier = Modifier.width(6.dp))
                    Icon(
                        imageVector = Icons.AutoMirrored.Filled.ArrowForward,
                        contentDescription = null,
                        tint = Color.White,
                        modifier = Modifier.size(16.dp)
                    )
                }

                Spacer(modifier = Modifier.height(4.dp))

                Box(modifier = Modifier.fillMaxWidth()) {
                    Image(
                        painter = painterResource(id = R.drawable.speak_experts_team),
                        contentDescription = "Ionoxe Experts",
                        contentScale = androidx.compose.ui.layout.ContentScale.FillWidth,
                        modifier = Modifier
                            .fillMaxWidth()
                            .height(270.dp)
                    )
                    Surface(
                        shape = RoundedCornerShape(50),
                        color = Color(0xFF0F172A),
                        modifier = Modifier
                            .align(Alignment.BottomEnd)
                            .padding(10.dp)
                            .clickable { showDemoForm = true }
                    ) {
                        Row(
                            modifier = Modifier.padding(horizontal = 12.dp, vertical = 7.dp),
                            verticalAlignment = Alignment.CenterVertically
                        ) {
                            Text(
                                text = "Book a Demo",
                                fontSize = 11.5.sp,
                                fontWeight = FontWeight.SemiBold,
                                color = Color.White
                            )
                            Spacer(modifier = Modifier.width(6.dp))
                            Icon(
                                imageVector = Icons.AutoMirrored.Filled.Help,
                                contentDescription = null,
                                tint = Color.White,
                                modifier = Modifier.size(14.dp)
                            )
                        }
                    }
                }
            }
        }
    }
}

/**
 * Bottom Navigation Bar
 */
@Composable
fun DashboardBottomNavigation(
    selectedTab: Int = 0,
    pendingTasks: Int = 0,
    onTabSelected: (Int) -> Unit = {}
) {
    NavigationBar(
        containerColor = Color.White,
        tonalElevation = 0.dp
    ) {
        NavigationBarItem(
            selected = selectedTab == 0,
            onClick = { onTabSelected(0) },
            icon = { Icon(Icons.Default.Home, contentDescription = "Home") },
            label = { Text("Home", fontSize = 10.sp) },
            colors = NavigationBarItemDefaults.colors(
                selectedIconColor = BrandGreen,
                selectedTextColor = BrandGreen,
                indicatorColor = Color(0xFFDCFCE7)
            )
        )
        NavigationBarItem(
            selected = selectedTab == 1,
            onClick = { onTabSelected(1) },
            icon = { Icon(Icons.AutoMirrored.Filled.MenuBook, contentDescription = "Courses") },
            label = { Text("Courses", fontSize = 10.sp) },
            colors = NavigationBarItemDefaults.colors(
                selectedIconColor = BrandGreen,
                selectedTextColor = BrandGreen,
                indicatorColor = Color(0xFFDCFCE7)
            )
        )
        NavigationBarItem(
            selected = selectedTab == 2,
            onClick = { onTabSelected(2) },
            icon = {
                BadgedBox(
                    badge = {
                        if (pendingTasks > 0) {
                            Badge(containerColor = BrandGreen) {
                                Text(pendingTasks.toString(), color = Color.White)
                            }
                        }
                    }
                ) {
                    Icon(Icons.AutoMirrored.Filled.Assignment, contentDescription = "Tasks")
                }
            },
            label = { Text("Tasks", fontSize = 10.sp) },
            colors = NavigationBarItemDefaults.colors(
                selectedIconColor = BrandGreen,
                selectedTextColor = BrandGreen,
                indicatorColor = Color(0xFFDCFCE7)
            )
        )
        NavigationBarItem(
            selected = selectedTab == 3,
            onClick = { onTabSelected(3) },
            icon = { Icon(Icons.Default.CalendarMonth, contentDescription = "Attendance") },
            label = { Text("Attendance", fontSize = 10.sp) },
            colors = NavigationBarItemDefaults.colors(
                selectedIconColor = BrandGreen,
                selectedTextColor = BrandGreen,
                indicatorColor = Color(0xFFDCFCE7)
            )
        )
        NavigationBarItem(
            selected = selectedTab == 4,
            onClick = { onTabSelected(4) },
            icon = { Icon(Icons.Default.Person, contentDescription = "Profile") },
            label = { Text("Profile", fontSize = 10.sp) },
            colors = NavigationBarItemDefaults.colors(
                selectedIconColor = BrandGreen,
                selectedTextColor = BrandGreen,
                indicatorColor = Color(0xFFDCFCE7)
            )
        )
    }
}

/**
 * Mock Data Generator
 */
fun createMockDashboardData(studentName: String = "Student"): DashboardResponse {
    return DashboardResponse(
        status = "success",
        studentName = studentName,
        studentId = "IO-ST251101",
        enrolledCount = 2,
        quizCount = 0,
        assignmentsPending = 1,
        notifCount = 1,
        nextClass = NextClass(
            courseTitle = "Artificial Intelligence & Machine Learning",
            trainerName = "Lead Instructor",
            startDate = "Today",
            startTime = "06:00 PM",
            meetingLink = "https://meet.google.com"
        ),
        weeklySchedules = listOf(
            ScheduleItem(
                id = 101,
                courseTitle = "AI & Machine Learning Concepts",
                trainerName = "Lead Instructor",
                startDate = "Today",
                startTime = "06:00 PM",
                meetingLink = "https://meet.google.com",
                isLive = true,
                isToday = true
            )
        ),
        courses = listOf(
            CourseItem(
                id = 1,
                title = "Artificial Intelligence & Machine Learning",
                description = "Understand how machines learn, think, and make predictions.",
                thumbnail = "https://iili.io/fViYYl9.png"
            ),
            CourseItem(
                id = 2,
                title = "Full Stack Web Development (MERN)",
                description = "HTML, CSS, JS, React, Node.js, Express, MongoDB.",
                thumbnail = ""
            )
        ),
        jobs = listOf(
            JobItem(
                id = 2,
                title = "Machine Learning Engineer",
                company = "Levino Softlabs",
                location = "Work From Office",
                description = "Build and train machine learning models.",
                postedDate = "2026-04-18"
            )
        )
    )
}

@Preview(showBackground = true)
@Composable
fun DashboardPreview() {
    IONOXELMSTheme {
        DashboardContent(
            dashboardData = createMockDashboardData("Kota Mounika")
        )
    }
}
