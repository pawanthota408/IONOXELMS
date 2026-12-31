Startpackage com.Ionoxetechlms.ui.profile

import androidx.compose.foundation.BorderStroke
import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.filled.ArrowForward
import androidx.compose.material.icons.automirrored.filled.ExitToApp
import androidx.compose.material.icons.filled.Edit
import androidx.compose.material.icons.filled.Person
import androidx.compose.material.icons.filled.School
import androidx.compose.material.icons.filled.WorkspacePremium
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.Button
import androidx.compose.material3.ButtonDefaults
import androidx.compose.material3.Card
import androidx.compose.material3.CardDefaults
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.HorizontalDivider
import androidx.compose.material3.Icon
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Surface
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.tooling.preview.Preview
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.Ionoxetechlms.data.api.ApiClient
import com.Ionoxetechlms.data.api.ProfileResponse
import com.Ionoxetechlms.ui.theme.IONOXELMSTheme
import com.Ionoxetechlms.ui.theme.LightGreenSoft
import com.Ionoxetechlms.ui.theme.ProfessionalGreen
import kotlinx.coroutines.launch

val BrandOrange = Color(0xFFF97316)
val OrangeBg = Color(0xFFFFF7ED)
val OrangeBorder = Color(0x33F97316)
val NavyDark = Color(0xFF0F172A)
val LightMuted = Color(0xFF94A3B8)

/**
 * Student Profile Screen in Jetpack Compose
 * Replicates web 'profile.php'
 */
@Composable
fun ProfileScreen(
    studentId: Int = 2,
    studentName: String = "Student",
    onLogoutClick: () -> Unit = {},
    onCertificatesClick: () -> Unit = {}
) {
    val coroutineScope = rememberCoroutineScope()
    var isLoading by remember { mutableStateOf(true) }
    var profileData by remember { mutableStateOf<ProfileResponse?>(null) }
    var showEditDialog by remember { mutableStateOf(false) }

    // Edit form fields
    var editName by remember { mutableStateOf("") }
    var editEmail by remember { mutableStateOf("") }
    var editPhone by remember { mutableStateOf("") }
    var editAddress by remember { mutableStateOf("") }

    LaunchedEffect(studentId) {
        try {
            val res = ApiClient.apiService.getProfile(studentId)
            if (res.isSuccessful && res.body() != null) {
                profileData = res.body()
            }
        } catch (_: Exception) {
            // Mock Fallback
            profileData = ProfileResponse(
                status = "success",
                id = studentId,
                studentId = "IO-ST251101",
                name = studentName,
                email = "mounika030721@gmail.com",
                phone = "+91 98765 43210",
                address = "Hyderabad, Telangana",
                batchName = "AI/ML Batch 2026",
                createdAt = "15 Nov 2025"
            )
        } finally {
            isLoading = false
        }
    }

    val p = profileData ?: ProfileResponse("success")
    var showNotesDialog by remember { mutableStateOf(false) }
    var noteInput by remember { mutableStateOf("") }
    var savedNotes by remember { mutableStateOf<List<String>>(emptyList()) }

    LaunchedEffect(showNotesDialog) {
        if (showNotesDialog) {
            try {
                val res = ApiClient.apiService.getStudentNotes(studentId)
                val arr = res.body()?.getAsJsonArray("notes")
                if (arr != null) {
                    savedNotes = arr.mapNotNull { it.asJsonObject.get("note_text")?.asString }
                }
            } catch (_: Exception) {}
        }
    }

    if (showNotesDialog) {
        androidx.compose.material3.AlertDialog(
            onDismissRequest = { showNotesDialog = false },
            containerColor = Color.White,
            title = { Text("My Study Notes", fontWeight = FontWeight.Bold, color = NavyDark) },
            text = {
                Column(verticalArrangement = Arrangement.spacedBy(10.dp)) {
                    androidx.compose.material3.OutlinedTextField(
                        value = noteInput,
                        onValueChange = { noteInput = it },
                        label = { Text("Write a note...") },
                        minLines = 2,
                        modifier = Modifier.fillMaxWidth()
                    )
                    if (savedNotes.isNotEmpty()) {
                        Text("Saved Notes:", fontSize = 12.sp, fontWeight = FontWeight.Bold, color = NavyDark)
                        savedNotes.take(5).forEach { n ->
                            Surface(
                                shape = RoundedCornerShape(8.dp),
                                color = Color(0xFFF8FAFC),
                                border = BorderStroke(1.dp, Color(0xFFE2E8F0)),
                                modifier = Modifier.fillMaxWidth()
                            ) {
                                Text(n, fontSize = 12.sp, color = NavyDark, modifier = Modifier.padding(8.dp))
                            }
                        }
                    }
                }
            },
            confirmButton = {
                Button(
                    onClick = {
                        val txt = noteInput.trim()
                        if (txt.isNotEmpty()) {
                            coroutineScope.launch {
                                try {
                                    ApiClient.apiService.saveStudentNote(
                                        mapOf("student_id" to studentId, "note_text" to txt)
                                    )
                                    savedNotes = listOf(txt) + savedNotes
                                    noteInput = ""
                                } catch (_: Exception) {}
                            }
                        }
                    },
                    colors = ButtonDefaults.buttonColors(containerColor = Color(0xFF7C3AED))
                ) {
                    Text("Save Note", color = Color.White)
                }
            },
            dismissButton = {
                androidx.compose.material3.TextButton(onClick = { showNotesDialog = false }) {
                    Text("Close", color = Color(0xFF64748B))
                }
            }
        )
    }

    Surface(
        modifier = Modifier.fillMaxSize(),
        color = Color(0xFFF0F4F8)
    ) {
        if (isLoading) {
            Box(modifier = Modifier.fillMaxSize(), contentAlignment = Alignment.Center) {
                CircularProgressIndicator(color = ProfessionalGreen)
            }
        } else {
            LazyColumn(
                modifier = Modifier
                    .fillMaxSize()
                    .background(Color(0xFFF8FAFC))
                    .padding(horizontal = 16.dp),
                verticalArrangement = Arrangement.spacedBy(16.dp),
                contentPadding = PaddingValues(top = 16.dp, bottom = 32.dp)
            ) {
                // Corporate EdTech Profile Hero Card
                item {
                    Box(
                        modifier = Modifier
                            .fillMaxWidth()
                            .background(
                                brush = androidx.compose.ui.graphics.Brush.horizontalGradient(
                                    colors = listOf(Color(0xFF4F46E5), Color(0xFF7C3AED), Color(0xFFF97316))
                                ),
                                shape = RoundedCornerShape(22.dp)
                            )
                            .padding(20.dp)
                    ) {
                        Row(
                            modifier = Modifier.fillMaxWidth(),
                            horizontalArrangement = Arrangement.SpaceBetween,
                            verticalAlignment = Alignment.CenterVertically
                        ) {
                            Column {
                                Text(
                                    text = "STUDENT PROFILE",
                                    fontSize = 10.sp,
                                    fontWeight = FontWeight.Bold,
                                    color = Color.White.copy(alpha = 0.85f),
                                    letterSpacing = 1.sp
                                )
                                Text(
                                    text = studentName,
                                    fontSize = 22.sp,
                                    fontWeight = FontWeight.ExtraBold,
                                    color = Color.White
                                )
                                Text(
                                    text = "ID: #$studentId",
                                    fontSize = 12.sp,
                                    color = Color.White.copy(alpha = 0.85f)
                                )
                            }
                            Surface(
                                shape = RoundedCornerShape(20.dp),
                                color = Color.White.copy(alpha = 0.22f)
                            ) {
                                Text(
                                    text = "ACTIVE",
                                    fontSize = 10.sp,
                                    fontWeight = FontWeight.Bold,
                                    color = Color.White,
                                    modifier = Modifier.padding(horizontal = 12.dp, vertical = 5.dp)
                                )
                            }
                        }
                    }
                }

                // Profile Details & Menu Card
                item {
                    Surface(
                        shape = RoundedCornerShape(20.dp),
                        color = Color.White,
                        border = BorderStroke(1.dp, Color(0xFFE2E8F0)),
                        modifier = Modifier.fillMaxWidth()
                    ) {
                        Column(
                            modifier = Modifier
                                .fillMaxWidth()
                                .padding(20.dp),
                            verticalArrangement = Arrangement.spacedBy(16.dp)
                        ) {
                            Row(
                                modifier = Modifier.fillMaxWidth(),
                                verticalAlignment = Alignment.CenterVertically
                            ) {
                                Box(
                                    modifier = Modifier
                                        .size(72.dp)
                                        .clip(RoundedCornerShape(18.dp))
                                        .background(Color(0xFFEDE9FE)),
                                    contentAlignment = Alignment.Center
                                ) {
                                    val initial = (p.name ?: "S").take(1).uppercase()
                                    Text(
                                        text = initial,
                                        fontSize = 28.sp,
                                        fontWeight = FontWeight.Bold,
                                        color = Color(0xFF6D28D9)
                                    )
                                }

                                Spacer(modifier = Modifier.width(16.dp))

                                Column(modifier = Modifier.weight(1f)) {
                                    Text(
                                        text = p.name ?: "Student",
                                        fontSize = 19.sp,
                                        fontWeight = FontWeight.Bold,
                                        color = NavyDark
                                    )
                                    Spacer(modifier = Modifier.height(4.dp))
                                    Text(
                                        text = p.batchName ?: p.email ?: "Student",
                                        fontSize = 13.sp,
                                        color = Color(0xFF64748B)
                                    )
                                }
                            }

                            // 2 Pill Action Buttons (Achievements & Notes)
                            Row(
                                modifier = Modifier.fillMaxWidth(),
                                horizontalArrangement = Arrangement.spacedBy(10.dp)
                            ) {
                                Surface(
                                    shape = RoundedCornerShape(50),
                                    color = Color(0xFFF1F5F9),
                                    modifier = Modifier
                                        .weight(1f)
                                        .clickable { onCertificatesClick() }
                                ) {
                                    Text(
                                        text = "Achievements",
                                        fontSize = 13.sp,
                                        fontWeight = FontWeight.SemiBold,
                                        color = NavyDark,
                                        textAlign = androidx.compose.ui.text.style.TextAlign.Center,
                                        modifier = Modifier.padding(vertical = 10.dp)
                                    )
                                }
                                Surface(
                                    shape = RoundedCornerShape(50),
                                    color = Color(0xFFF1F5F9),
                                    modifier = Modifier
                                        .weight(1f)
                                        .clickable { showNotesDialog = true }
                                ) {
                                    Text(
                                        text = "Notes",
                                        fontSize = 13.sp,
                                        fontWeight = FontWeight.SemiBold,
                                        color = NavyDark,
                                        textAlign = androidx.compose.ui.text.style.TextAlign.Center,
                                        modifier = Modifier.padding(vertical = 10.dp)
                                    )
                                }
                            }

                            // About Section
                            Column(verticalArrangement = Arrangement.spacedBy(4.dp)) {
                                Text(
                                    text = "About",
                                    fontSize = 15.sp,
                                    fontWeight = FontWeight.Bold,
                                    color = NavyDark
                                )
                                Text(
                                    text = "Enrolled in ${p.batchName ?: "Ionoxe LMS"}. Email: ${p.email ?: "N/A"} • ID: ${p.studentId ?: "N/A"}",
                                    fontSize = 13.sp,
                                    color = Color(0xFF475569),
                                    lineHeight = 19.sp
                                )
                            }
                        }
                    }
                }
                // Personal Info Card
                item {
                    Card(
                        modifier = Modifier.fillMaxWidth(),
                        shape = RoundedCornerShape(14.dp),
                        colors = CardDefaults.cardColors(containerColor = Color.White),
                        border = BorderStroke(1.dp, Color(0xFFE2E8F0))
                    ) {
                        Column(modifier = Modifier.padding(18.dp)) {
                            Row(verticalAlignment = Alignment.CenterVertically) {
                                Icon(Icons.Default.Person, contentDescription = null, tint = BrandOrange, modifier = Modifier.size(18.dp))
                                Spacer(modifier = Modifier.width(8.dp))
                                Text("Personal Information", fontSize = 14.sp, fontWeight = FontWeight.Bold, color = NavyDark)
                            }

                            Spacer(modifier = Modifier.height(12.dp))
                            HorizontalDivider(color = Color(0xFFF1F5F9))
                            Spacer(modifier = Modifier.height(12.dp))

                            ProfileInfoRow("FULL NAME", p.name ?: "Not provided")
                            Spacer(modifier = Modifier.height(10.dp))
                            ProfileInfoRow("EMAIL ADDRESS", p.email ?: "Not provided")
                            Spacer(modifier = Modifier.height(10.dp))
                            ProfileInfoRow("PHONE NUMBER", if (!p.phone.isNullOrBlank()) p.phone else "Not provided")
                            Spacer(modifier = Modifier.height(10.dp))
                            ProfileInfoRow("ADDRESS", if (!p.address.isNullOrBlank()) p.address else "Not provided")
                        }
                    }
                }

                // Academic Details Card
                item {
                    Card(
                        modifier = Modifier.fillMaxWidth(),
                        shape = RoundedCornerShape(14.dp),
                        colors = CardDefaults.cardColors(containerColor = Color.White),
                        border = BorderStroke(1.dp, Color(0xFFE2E8F0))
                    ) {
                        Column(modifier = Modifier.padding(18.dp)) {
                            Row(verticalAlignment = Alignment.CenterVertically) {
                                Icon(Icons.Default.School, contentDescription = null, tint = ProfessionalGreen, modifier = Modifier.size(18.dp))
                                Spacer(modifier = Modifier.width(8.dp))
                                Text("Academic Details", fontSize = 14.sp, fontWeight = FontWeight.Bold, color = NavyDark)
                            }

                            Spacer(modifier = Modifier.height(12.dp))
                            HorizontalDivider(color = Color(0xFFF1F5F9))
                            Spacer(modifier = Modifier.height(12.dp))

                            ProfileInfoRow("STUDENT ID", p.studentId ?: "IO-ST251101")
                            Spacer(modifier = Modifier.height(10.dp))
                            ProfileInfoRow("BATCH", p.batchName ?: "General Batch")
                            Spacer(modifier = Modifier.height(10.dp))
                            ProfileInfoRow("ACCOUNT CREATED", p.createdAt ?: "Joined recently")
                            Spacer(modifier = Modifier.height(10.dp))
                            ProfileInfoRow("ACCOUNT STATUS", "Active ✓")
                        }
                    }
                }

                // Certifications Quick Action Card
                item {
                    Card(
                        modifier = Modifier
                            .fillMaxWidth()
                            .clickable { onCertificatesClick() },
                        shape = RoundedCornerShape(14.dp),
                        colors = CardDefaults.cardColors(containerColor = Color.White),
                        border = BorderStroke(1.dp, Color(0xFFE2E8F0))
                    ) {
                        Row(
                            modifier = Modifier
                                .fillMaxWidth()
                                .padding(16.dp),
                            horizontalArrangement = Arrangement.SpaceBetween,
                            verticalAlignment = Alignment.CenterVertically
                        ) {
                            Row(verticalAlignment = Alignment.CenterVertically) {
                                Box(
                                    modifier = Modifier
                                        .size(40.dp)
                                        .clip(RoundedCornerShape(10.dp))
                                        .background(OrangeBg),
                                    contentAlignment = Alignment.Center
                                ) {
                                    Icon(Icons.Default.WorkspacePremium, contentDescription = null, tint = BrandOrange, modifier = Modifier.size(20.dp))
                                }
                                Spacer(modifier = Modifier.width(12.dp))
                                Column {
                                    Text("Certifications & Credentials", fontSize = 14.sp, fontWeight = FontWeight.Bold, color = NavyDark)
                                    Text("View and download verified certificates", fontSize = 11.sp, color = LightMuted)
                                }
                            }

                            Icon(Icons.AutoMirrored.Filled.ArrowForward, contentDescription = "Open", tint = BrandOrange, modifier = Modifier.size(18.dp))
                        }
                    }
                }

                // Logout Card
                item {
                    Card(
                        modifier = Modifier
                            .fillMaxWidth()
                            .clickable { onLogoutClick() },
                        shape = RoundedCornerShape(14.dp),
                        colors = CardDefaults.cardColors(containerColor = Color(0xFFFEF2F2)),
                        border = BorderStroke(1.dp, Color(0x33DC2626))
                    ) {
                        Row(
                            modifier = Modifier
                                .fillMaxWidth()
                                .padding(16.dp),
                            horizontalArrangement = Arrangement.Center,
                            verticalAlignment = Alignment.CenterVertically
                        ) {
                            Icon(Icons.AutoMirrored.Filled.ExitToApp, contentDescription = "Sign Out", tint = Color(0xFFDC2626), modifier = Modifier.size(18.dp))
                            Spacer(modifier = Modifier.width(8.dp))
                            Text("Sign Out of Account", fontSize = 14.sp, fontWeight = FontWeight.Bold, color = Color(0xFFDC2626))
                        }
                    }
                }
            }
        }

        // Edit Profile Modal Dialog
        if (showEditDialog) {
            AlertDialog(
                onDismissRequest = { showEditDialog = false },
                title = { Text("Edit Profile", fontWeight = FontWeight.Bold, color = NavyDark) },
                text = {
                    Column(verticalArrangement = Arrangement.spacedBy(10.dp)) {
                        OutlinedTextField(
                            value = editName,
                            onValueChange = { editName = it },
                            label = { Text("Full Name *") },
                            modifier = Modifier.fillMaxWidth()
                        )
                        OutlinedTextField(
                            value = editEmail,
                            onValueChange = { editEmail = it },
                            label = { Text("Email Address *") },
                            modifier = Modifier.fillMaxWidth()
                        )
                        OutlinedTextField(
                            value = editPhone,
                            onValueChange = { editPhone = it },
                            label = { Text("Phone Number") },
                            modifier = Modifier.fillMaxWidth()
                        )
                        OutlinedTextField(
                            value = editAddress,
                            onValueChange = { editAddress = it },
                            label = { Text("Address") },
                            modifier = Modifier.fillMaxWidth()
                        )
                    }
                },
                confirmButton = {
                    Button(
                        onClick = {
                            showEditDialog = false
                            isLoading = true
                            coroutineScope.launch {
                                try {
                                    val res = ApiClient.apiService.updateProfile(
                                        studentId = studentId,
                                        updateProfile = 1,
                                        name = editName,
                                        email = editEmail,
                                        phone = editPhone,
                                        address = editAddress
                                    )
                                    if (res.isSuccessful && res.body() != null) {
                                        profileData = res.body()
                                    }
                                } catch (_: Exception) {}
                                isLoading = false
                            }
                        },
                        colors = ButtonDefaults.buttonColors(containerColor = BrandOrange)
                    ) {
                        Text("Save Changes", color = Color.White, fontWeight = FontWeight.Bold)
                    }
                },
                dismissButton = {
                    TextButton(onClick = { showEditDialog = false }) {
                        Text("Cancel", color = LightMuted)
                    }
                }
            )
        }
    }
}

@Composable
fun ProfileInfoRow(label: String, value: String) {
    Column {
        Text(text = label, fontSize = 9.sp, fontWeight = FontWeight.Bold, color = LightMuted, letterSpacing = 0.6.sp)
        Spacer(modifier = Modifier.height(2.dp))
        Text(text = value, fontSize = 13.sp, fontWeight = FontWeight.SemiBold, color = NavyDark)
    }
}

@Preview(showBackground = true)
@Composable
fun ProfileScreenPreview() {
    IONOXELMSTheme {
        ProfileScreen()
    }
}
