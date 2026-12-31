package com.Ionoxetechlms.ui.courses

import androidx.activity.compose.BackHandler
import androidx.compose.foundation.BorderStroke
import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.filled.ArrowBack
import androidx.compose.material.icons.filled.PlayCircle
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.Ionoxetechlms.data.api.*
import com.Ionoxetechlms.ui.theme.ProfessionalGreen

private val BrandOrange = Color(0xFFF97316)

@Composable
fun CourseDashboardScreen(
    studentId: Int,
    courseId: Int,
    onBackClick: () -> Unit,
    onViewAllLessons: () -> Unit,
    onJoinLiveClass: (String) -> Unit,
    onAssignmentClick: (Int, String) -> Unit
) {
    var isLoading by remember { mutableStateOf(true) }
    var courseTitle by remember { mutableStateOf("Course Dashboard") }
    var lessons by remember { mutableStateOf<List<LessonItem>>(emptyList()) }
    var courseAssignments by remember { mutableStateOf<List<AssignmentItem>>(emptyList()) }
    var nextSchedule by remember { mutableStateOf<ScheduleItem?>(null) }
    var attendedCount by remember { mutableIntStateOf(0) }
    var totalClassesCount by remember { mutableIntStateOf(0) }

    BackHandler { onBackClick() }

    LaunchedEffect(studentId, courseId) {
        try {
            val lRes = ApiClient.apiService.getCourseLessons(studentId, courseId)
            if (lRes.isSuccessful && lRes.body() != null) {
                val b = lRes.body()!!
                courseTitle = lessons.firstOrNull()?.title ?: courseTitle
                lessons = b.lessons
            }
            val aRes = ApiClient.apiService.getAssignments(studentId)
            if (aRes.isSuccessful && aRes.body() != null) {
                courseAssignments = aRes.body()!!.assignments.filter {
                    it.courseName.equals(courseTitle, ignoreCase = true)
                }
            }
            val dRes = ApiClient.apiService.getDashboard(studentId)
            if (dRes.isSuccessful && dRes.body() != null) {
                nextSchedule = dRes.body()!!.weeklySchedules.firstOrNull {
                    it.courseTitle.equals(courseTitle, ignoreCase = true)
                }
            }
            val attRes = ApiClient.apiService.getAttendance(studentId)
            if (attRes.isSuccessful && attRes.body() != null) {
                val recs = attRes.body()!!.records.filter {
                    it.courseName.equals(courseTitle, ignoreCase = true)
                }
                totalClassesCount = recs.size
                attendedCount = recs.count { it.status.equals("present", ignoreCase = true) }
            }
        } catch (_: Exception) {
        } finally {
            isLoading = false
        }
    }

    val completedLessons = 0
    val progressPct = if (lessons.isNotEmpty()) (completedLessons * 100) / lessons.size else 0

    Surface(
        modifier = Modifier.fillMaxSize().statusBarsPadding().navigationBarsPadding(),
        color = Color(0xFFF8FAFC)
    ) {
        Column(modifier = Modifier.fillMaxSize()) {
            Surface(modifier = Modifier.fillMaxWidth(), color = Color.White, shadowElevation = 2.dp) {
                Row(
                    modifier = Modifier.fillMaxWidth().padding(horizontal = 12.dp, vertical = 10.dp),
                    verticalAlignment = Alignment.CenterVertically
                ) {
                    IconButton(onClick = onBackClick) {
                        Icon(Icons.AutoMirrored.Filled.ArrowBack, contentDescription = "Back", tint = NavyDark)
                    }
                    Text(
                        text = courseTitle,
                        fontSize = 17.sp,
                        fontWeight = FontWeight.Bold,
                        color = NavyDark,
                        maxLines = 1,
                        overflow = TextOverflow.Ellipsis
                    )
                }
            }

            if (isLoading) {
                Box(modifier = Modifier.fillMaxSize(), contentAlignment = Alignment.Center) {
                    CircularProgressIndicator(color = BrandOrange)
                }
            } else {
                LazyColumn(
                    modifier = Modifier.fillMaxSize(),
                    contentPadding = PaddingValues(16.dp),
                    verticalArrangement = Arrangement.spacedBy(14.dp)
                ) {
                    // Hero Progress Banner
                    item {
                        Box(
                            modifier = Modifier
                                .fillMaxWidth()
                                .background(
                                    Brush.horizontalGradient(listOf(Color(0xFF4F46E5), Color(0xFF7C3AED), Color(0xFFF97316))),
                                    shape = RoundedCornerShape(18.dp)
                                )
                                .padding(18.dp)
                        ) {
                            Column(verticalArrangement = Arrangement.spacedBy(6.dp)) {
                                Text("COURSE OVERVIEW", fontSize = 10.sp, fontWeight = FontWeight.Bold, color = Color.White.copy(alpha = 0.85f))
                                Text("$progressPct% Overall Progress", fontSize = 22.sp, fontWeight = FontWeight.ExtraBold, color = Color.White)
                                Text("$completedLessons of ${lessons.size} lessons completed", fontSize = 12.sp, color = Color.White.copy(alpha = 0.9f))
                            }
                        }
                    }

                    // 4 Stats Cards
                    item {
                        Row(modifier = Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(10.dp)) {
                            CourseStatCard(Modifier.weight(1f), "Total Classes", "$totalClassesCount", Color(0xFF4F46E5))
                            CourseStatCard(Modifier.weight(1f), "Attended", "$attendedCount", ProfessionalGreen)
                        }
                        Spacer(modifier = Modifier.height(10.dp))
                        Row(modifier = Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(10.dp)) {
                            CourseStatCard(Modifier.weight(1f), "Assignments", "${courseAssignments.size}", BrandOrange)
                            CourseStatCard(Modifier.weight(1f), "Progress", "$progressPct%", Color(0xFF7C3AED))
                        }
                    }

                    // Scheduled Class Card
                    nextSchedule?.let { sched ->
                        item {
                            Surface(
                                shape = RoundedCornerShape(16.dp),
                                color = Color.White,
                                border = BorderStroke(1.dp, Color(0xFFE2E8F0)),
                                modifier = Modifier.fillMaxWidth()
                            ) {
                                Row(
                                    modifier = Modifier.padding(16.dp),
                                    horizontalArrangement = Arrangement.SpaceBetween,
                                    verticalAlignment = Alignment.CenterVertically
                                ) {
                                    Column(modifier = Modifier.weight(1f)) {
                                        Text(
                                            text = if (sched.isLive) "LIVE CLASS NOW" else "SCHEDULED CLASS",
                                            fontSize = 10.sp,
                                            fontWeight = FontWeight.Bold,
                                            color = if (sched.isLive) Color(0xFFDC2626) else Color(0xFF4F46E5)
                                        )
                                        Text("${sched.startDate} • ${sched.startTime}", fontSize = 14.sp, fontWeight = FontWeight.Bold, color = NavyDark)
                                        Text("Trainer: ${sched.trainerName ?: "Instructor"}", fontSize = 12.sp, color = Color(0xFF64748B))
                                    }
                                    Button(
                                        onClick = { sched.meetingLink?.let(onJoinLiveClass) },
                                        colors = ButtonDefaults.buttonColors(containerColor = BrandOrange),
                                        shape = RoundedCornerShape(10.dp)
                                    ) {
                                        Text("JOIN", fontSize = 12.sp, fontWeight = FontWeight.Bold)
                                    }
                                }
                            }
                        }
                    }

                    // Latest Assignment Card
                    courseAssignments.firstOrNull()?.let { latest ->
                        item {
                            Surface(
                                shape = RoundedCornerShape(16.dp),
                                color = Color.White,
                                border = BorderStroke(1.dp, Color(0xFFE2E8F0)),
                                modifier = Modifier.fillMaxWidth().clickable {
                                    onAssignmentClick(latest.id, latest.state.lowercase())
                                }
                            ) {
                                Column(modifier = Modifier.padding(16.dp), verticalArrangement = Arrangement.spacedBy(4.dp)) {
                                    Text("LATEST ASSIGNMENT", fontSize = 10.sp, fontWeight = FontWeight.Bold, color = BrandOrange)
                                    Text(latest.title ?: "Assignment", fontSize = 15.sp, fontWeight = FontWeight.Bold, color = NavyDark)
                                    Text("Due: ${latest.dueDate ?: "N/A"} • ${latest.totalMarks} Marks", fontSize = 12.sp, color = Color(0xFF64748B))
                                }
                            }
                        }
                    }

                    // Lessons Preview Header + View All
                    item {
                        Row(
                            modifier = Modifier.fillMaxWidth(),
                            horizontalArrangement = Arrangement.SpaceBetween,
                            verticalAlignment = Alignment.CenterVertically
                        ) {
                            Text("Course Lessons (${lessons.size})", fontSize = 16.sp, fontWeight = FontWeight.Bold, color = NavyDark)
                            TextButton(onClick = onViewAllLessons) {
                                Text("View All", fontWeight = FontWeight.Bold, color = Color(0xFF4F46E5))
                            }
                        }
                    }

                    items(lessons.take(5)) { lesson ->
                        Surface(
                            shape = RoundedCornerShape(12.dp),
                            color = Color.White,
                            border = BorderStroke(1.dp, Color(0xFFE2E8F0)),
                            modifier = Modifier.fillMaxWidth().clickable { onViewAllLessons() }
                        ) {
                            Row(
                                modifier = Modifier.padding(14.dp),
                                verticalAlignment = Alignment.CenterVertically,
                                horizontalArrangement = Arrangement.spacedBy(10.dp)
                            ) {
                                Icon(Icons.Default.PlayCircle, contentDescription = null, tint = Color(0xFF4F46E5))
                                Column(modifier = Modifier.weight(1f)) {
                                    Text(lesson.title ?: "Lesson", fontSize = 14.sp, fontWeight = FontWeight.SemiBold, color = NavyDark, maxLines = 1, overflow = TextOverflow.Ellipsis)
                                    val isDone = false
                                    Text(if (isDone) "Completed" else "Pending", fontSize = 11.sp, color = if (isDone) ProfessionalGreen else Color(0xFF64748B))
                                }
                            }
                        }
                    }
                }
            }
        }
    }
}

@Composable
private fun CourseStatCard(modifier: Modifier, label: String, value: String, accent: Color) {
    Surface(
        modifier = modifier,
        shape = RoundedCornerShape(14.dp),
        color = Color.White,
        border = BorderStroke(1.dp, Color(0xFFE2E8F0))
    ) {
        Column(modifier = Modifier.padding(14.dp)) {
            Text(label, fontSize = 11.sp, fontWeight = FontWeight.SemiBold, color = Color(0xFF64748B))
            Text(value, fontSize = 22.sp, fontWeight = FontWeight.ExtraBold, color = accent)
        }
    }
}
