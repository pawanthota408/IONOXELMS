package com.Ionoxetechlms

import android.os.Bundle
import androidx.activity.ComponentActivity
import androidx.activity.compose.setContent
import androidx.activity.enableEdgeToEdge
import androidx.compose.animation.Crossfade
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
import androidx.compose.ui.platform.LocalContext
import androidx.core.splashscreen.SplashScreen.Companion.installSplashScreen
import com.Ionoxetechlms.data.pref.UserPreferences
import com.Ionoxetechlms.ui.assignments.AssignmentAttemptScreen
import com.Ionoxetechlms.ui.assignments.AssignmentDetailScreen
import com.Ionoxetechlms.ui.certificates.CertificatesScreen
import com.Ionoxetechlms.ui.courses.CourseDashboardScreen
import com.Ionoxetechlms.ui.courses.CourseLessonsScreen
import com.Ionoxetechlms.ui.live.LiveClassScreen
import com.Ionoxetechlms.ui.dashboard.DashboardScreen
import com.Ionoxetechlms.ui.login.LoginScreen
import com.Ionoxetechlms.ui.splash.SplashScreen
import com.Ionoxetechlms.ui.theme.IONOXELMSTheme

enum class AppScreen {
    SPLASH,
    LOGIN,
    MAIN,
    COURSE_DASHBOARD,
    COURSE_LESSONS,
    ASSIGNMENT_ATTEMPT,
    LIVE_CLASS,
    ASSIGNMENT_DETAIL,
    CERTIFICATES
}

class MainActivity : ComponentActivity() {
    override fun onCreate(savedInstanceState: Bundle?) {
        installSplashScreen()
        super.onCreate(savedInstanceState)
        if (android.os.Build.VERSION.SDK_INT >= android.os.Build.VERSION_CODES.TIRAMISU) {
            requestPermissions(arrayOf(android.Manifest.permission.POST_NOTIFICATIONS), 101)
        }
        val workRequest = androidx.work.PeriodicWorkRequestBuilder<com.Ionoxetechlms.notifications.LmsNotificationWorker>(
            15, java.util.concurrent.TimeUnit.MINUTES
        ).build()
        androidx.work.WorkManager.getInstance(this).enqueueUniquePeriodicWork(
            "ionoxe_lms_notifications",
            androidx.work.ExistingPeriodicWorkPolicy.KEEP,
            workRequest
        )
        androidx.work.WorkManager.getInstance(this).enqueue(
            androidx.work.OneTimeWorkRequestBuilder<com.Ionoxetechlms.notifications.LmsNotificationWorker>().build()
        )
        enableEdgeToEdge()

        setContent {
            IONOXELMSTheme {
                val context = LocalContext.current
                var currentScreen by rememberSaveable { mutableStateOf(AppScreen.SPLASH) }
                var loggedInStudentId by rememberSaveable { mutableIntStateOf(UserPreferences.getStudentId(context)) }
                var loggedInStudentName by rememberSaveable { mutableStateOf(UserPreferences.getStudentName(context)) }
                var selectedCourseId by rememberSaveable { mutableIntStateOf(1) }
                var selectedAssignmentId by rememberSaveable { mutableIntStateOf(1) }
                var selectedMainTab by rememberSaveable { mutableIntStateOf(0) }

                Crossfade(targetState = currentScreen, label = "ScreenTransition") { screen ->
                    var liveClassUrl by remember { mutableStateOf("") }
                    when (screen) {
                        AppScreen.SPLASH -> {
                            SplashScreen(
                                onSplashFinished = {
                                    if (UserPreferences.isLoggedIn(context)) {
                                        loggedInStudentId = UserPreferences.getStudentId(context)
                                        loggedInStudentName = UserPreferences.getStudentName(context)
                                        currentScreen = AppScreen.MAIN
                                    } else {
                                        currentScreen = AppScreen.LOGIN
                                    }
                                }
                            )
                        }
                        AppScreen.LOGIN -> {
                            LoginScreen(
                                onLoginSuccess = { studentId, studentName ->
                                    UserPreferences.saveUserSession(context, studentId, studentName)
                                    loggedInStudentId = studentId
                                    loggedInStudentName = studentName
                                    currentScreen = AppScreen.MAIN
                                }
                            )
                        }
                        AppScreen.MAIN -> {
                            DashboardScreen(
                                studentId = loggedInStudentId,
                                studentName = loggedInStudentName,
                                selectedTab = selectedMainTab,
                                onOpenLiveClass = { url ->
                                    liveClassUrl = url
                                    currentScreen = AppScreen.LIVE_CLASS
                                },
                                onTabChanged = { selectedMainTab = it },
                                onLogoutClick = {
                                    UserPreferences.clearSession(context)
                                    currentScreen = AppScreen.LOGIN
                                },
                                onCourseClick = { courseId ->
                                    selectedCourseId = courseId
                                    currentScreen = AppScreen.COURSE_DASHBOARD
                                },
                                onAssignmentClick = { assignmentId, state ->
                                    selectedAssignmentId = assignmentId
                                    if (state.lowercase() == "open") {
                                        currentScreen = AppScreen.ASSIGNMENT_ATTEMPT
                                    } else {
                                        currentScreen = AppScreen.ASSIGNMENT_DETAIL
                                    }
                                },
                                onCertificatesClick = {
                                    currentScreen = AppScreen.CERTIFICATES
                                }
                            )
                        }
                        AppScreen.COURSE_DASHBOARD -> {
                            CourseDashboardScreen(
                                studentId = loggedInStudentId,
                                courseId = selectedCourseId,
                                onBackClick = { currentScreen = AppScreen.MAIN },
                                onViewAllLessons = { currentScreen = AppScreen.COURSE_LESSONS },
                                onJoinLiveClass = { url ->
                                    liveClassUrl = url
                                    currentScreen = AppScreen.LIVE_CLASS
                                },
                                onAssignmentClick = { aId, state ->
                                    selectedAssignmentId = aId
                                    currentScreen = if (state == "submitted" || state == "expired") AppScreen.ASSIGNMENT_DETAIL else AppScreen.ASSIGNMENT_ATTEMPT
                                }
                            )
                        }
                        AppScreen.COURSE_LESSONS -> {
                            CourseLessonsScreen(
                                studentId = loggedInStudentId,
                                courseId = selectedCourseId,
                                onBackClick = {
                                    currentScreen = AppScreen.MAIN
                                }
                            )
                        }
                        AppScreen.LIVE_CLASS -> {
                            val sep = if (liveClassUrl.contains("?")) "&" else "?"
                            val authedUrl = "${liveClassUrl}${sep}student_id=$loggedInStudentId&name=${android.net.Uri.encode(loggedInStudentName)}"
                            LiveClassScreen(
                                url = authedUrl,
                                onBackClick = { currentScreen = AppScreen.MAIN }
                            )
                        }
                        AppScreen.ASSIGNMENT_ATTEMPT -> {
                            AssignmentAttemptScreen(
                                studentId = loggedInStudentId,
                                assignmentId = selectedAssignmentId,
                                onSubmitted = {
                                    currentScreen = AppScreen.ASSIGNMENT_DETAIL
                                },
                                onBackClick = {
                                    currentScreen = AppScreen.MAIN
                                }
                            )
                        }
                        AppScreen.ASSIGNMENT_DETAIL -> {
                            AssignmentDetailScreen(
                                studentId = loggedInStudentId,
                                assignmentId = selectedAssignmentId,
                                onBackClick = {
                                    currentScreen = AppScreen.MAIN
                                }
                            )
                        }
                        AppScreen.CERTIFICATES -> {
                            CertificatesScreen(
                                studentId = loggedInStudentId,
                                onBackClick = {
                                    currentScreen = AppScreen.MAIN
                                }
                            )
                        }
                    }
                }
            }
        }
    }
}
