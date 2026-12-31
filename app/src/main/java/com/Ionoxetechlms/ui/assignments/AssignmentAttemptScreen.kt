package com.Ionoxetechlms.ui.assignments

import android.app.Activity
import android.view.WindowManager
import androidx.activity.compose.BackHandler
import androidx.compose.runtime.DisposableEffect
import androidx.compose.runtime.mutableStateListOf
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.platform.LocalLifecycleOwner
import androidx.lifecycle.Lifecycle
import androidx.lifecycle.LifecycleEventObserver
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
import androidx.compose.foundation.layout.statusBarsPadding
import androidx.compose.foundation.layout.navigationBarsPadding
import androidx.compose.foundation.lazy.LazyRow
import androidx.compose.foundation.lazy.itemsIndexed
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.filled.ArrowBack
import androidx.compose.material.icons.automirrored.filled.ArrowForward
import androidx.compose.material.icons.automirrored.filled.Send
import androidx.compose.material.icons.filled.CheckCircle
import androidx.compose.material.icons.filled.Schedule
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.Button
import androidx.compose.material3.ButtonDefaults
import androidx.compose.material3.Card
import androidx.compose.material3.CardDefaults
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.LinearProgressIndicator
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.OutlinedTextFieldDefaults
import androidx.compose.material3.Surface
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateMapOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.tooling.preview.Preview
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.Ionoxetechlms.data.api.ApiClient
import com.Ionoxetechlms.data.api.RunCodeRequest
import com.Ionoxetechlms.data.api.AssignmentDetailResponse
import com.Ionoxetechlms.data.api.AssignmentSubmitRequest
import com.Ionoxetechlms.data.api.QuestionDetail
import com.Ionoxetechlms.ui.theme.IONOXELMSTheme
import com.Ionoxetechlms.ui.theme.ProfessionalGreen
import kotlinx.coroutines.delay
import kotlinx.coroutines.launch
import java.util.Locale

/**
 * Assignment Attempt / Proctored Exam Screen in Jetpack Compose
 * Replicates web 'assignment_attempt.php' with BackHandler
 */
@Composable
fun AssignmentAttemptScreen(
    studentId: Int = 2,
    assignmentId: Int = 1,
    onSubmitted: () -> Unit = {},
    onBackClick: () -> Unit = {}
) {
    val coroutineScope = rememberCoroutineScope()
    var isLoading by remember { mutableStateOf(true) }
    var isSubmitting by remember { mutableStateOf(false) }
    var detail by remember { mutableStateOf<AssignmentDetailResponse?>(null) }
    var errorMessage by remember { mutableStateOf<String?>(null) }

    var currentQIndex by remember { mutableIntStateOf(0) }
    val studentAnswers = remember { mutableStateMapOf<String, String>() }
    var showSubmitDialog by remember { mutableStateOf(false) }
    var cheatCount by remember { mutableIntStateOf(0) }
    var showCheatWarning by remember { mutableStateOf(false) }
    var hasStartedExam by remember { mutableStateOf(false) }
    var showExitWarning by remember { mutableStateOf(false) }

    BackHandler {
        if (hasStartedExam && !isSubmitting) {
            showExitWarning = true
        } else {
            onBackClick()
        }
    }

    val context = LocalContext.current
    val lifecycleOwner = LocalLifecycleOwner.current

    // Security 1: Prevent screenshots & screen recording (FLAG_SECURE)
    DisposableEffect(Unit) {
        val window = (context as? Activity)?.window
        window?.addFlags(WindowManager.LayoutParams.FLAG_SECURE)
        onDispose {
            window?.clearFlags(WindowManager.LayoutParams.FLAG_SECURE)
        }
    }

    // Security 2: Detect app switching / backgrounding during exam
    DisposableEffect(lifecycleOwner, isLoading, isSubmitting, hasStartedExam) {
        val observer = LifecycleEventObserver { _, event ->
            if (event == Lifecycle.Event.ON_STOP && hasStartedExam && !isLoading && !isSubmitting && detail != null) {
                cheatCount += 1
                if (cheatCount >= 3) {
                    isSubmitting = true
                    onSubmitted()
                } else {
                    showCheatWarning = true
                }
            }
        }
        lifecycleOwner.lifecycle.addObserver(observer)
        onDispose {
            lifecycleOwner.lifecycle.removeObserver(observer)
        }
    }

    var remainingSeconds by remember { mutableIntStateOf(0) }

    LaunchedEffect(assignmentId) {
        try {
            val res = ApiClient.apiService.getAssignmentDetail(studentId, assignmentId)
            if (res.isSuccessful && res.body() != null) {
                detail = res.body()
                val mins = res.body()?.durationMinutes ?: 0
                if (mins > 0) remainingSeconds = mins * 60
            } else {
                errorMessage = "API Error ${res.code()}: ${res.message()}"
            }
        } catch (e: Exception) {
            errorMessage = "Error: ${e.localizedMessage ?: e.javaClass.simpleName}"
        } finally {
            isLoading = false
        }
    }

    // Timer countdown effect
    LaunchedEffect(remainingSeconds, isLoading, hasStartedExam) {
        if (hasStartedExam && remainingSeconds > 0 && !isSubmitting && !isLoading) {
            delay(1000L)
            remainingSeconds -= 1
        } else if (hasStartedExam && remainingSeconds == 0 && !isSubmitting && !isLoading && detail != null && (detail?.durationMinutes ?: 0) > 0) {
            // Auto submit when time expires
            showSubmitDialog = true
        }
    }

    val questions = detail?.questions ?: emptyList()
    val totalQuestions = questions.size.coerceAtLeast(1)
    val answeredCount = studentAnswers.size

    Surface(
        modifier = Modifier.fillMaxSize(),
        color = Color(0xFFF1F3F8)
    ) {
        if (isLoading) {
            Box(modifier = Modifier.fillMaxSize(), contentAlignment = Alignment.Center) {
                CircularProgressIndicator(color = ProfessionalGreen)
            }
        } else if (errorMessage != null) {
            Box(modifier = Modifier.fillMaxSize().padding(24.dp), contentAlignment = Alignment.Center) {
                Column(horizontalAlignment = Alignment.CenterHorizontally) {
                    Text(
                        text = errorMessage ?: "Unknown error",
                        color = Color(0xFFDC2626),
                        fontSize = 14.sp,
                        fontWeight = FontWeight.SemiBold
                    )
                    Spacer(modifier = Modifier.height(16.dp))
                    Button(onClick = onBackClick) {
                        Text("Go Back")
                    }
                }
            }
        } else if (!hasStartedExam) {
            Box(
                modifier = Modifier
                    .fillMaxSize()
                    .statusBarsPadding()
                    .navigationBarsPadding()
                    .padding(20.dp)
            ) {
                Column(
                    modifier = Modifier.fillMaxSize(),
                    verticalArrangement = Arrangement.SpaceBetween
                ) {
                    Column(verticalArrangement = Arrangement.spacedBy(12.dp)) {
                        Text(
                            text = detail?.title ?: "Assignment",
                            fontSize = 20.sp,
                            fontWeight = FontWeight.Bold,
                            color = NavyDark
                        )
                        if (!detail?.courseName.isNullOrBlank()) {
                            Text(
                                text = detail?.courseName ?: "",
                                fontSize = 14.sp,
                                fontWeight = FontWeight.Medium,
                                color = BrandOrange
                            )
                        }
                        Surface(
                            modifier = Modifier.fillMaxWidth(),
                            shape = RoundedCornerShape(14.dp),
                            color = Color.White,
                            border = BorderStroke(1.dp, LightBorder)
                        ) {
                            Column(
                                modifier = Modifier.padding(16.dp),
                                verticalArrangement = Arrangement.spacedBy(10.dp)
                            ) {
                                Text("Exam Instructions", fontSize = 15.sp, fontWeight = FontWeight.Bold, color = NavyDark)
                                Text("• Questions: ${detail?.questions?.size ?: 0}", fontSize = 13.sp, color = NavyDark)
                                Text("• Duration: ${detail?.durationMinutes ?: 0} mins", fontSize = 13.sp, color = NavyDark)
                                Text("• Total Marks: ${detail?.totalMarks ?: 0}", fontSize = 13.sp, color = NavyDark)
                                Text("• Screenshots and screen recording are blocked during the exam.", fontSize = 13.sp, color = LightMuted)
                                Text("• Do not switch apps or minimize the screen (3 violations will auto-submit).", fontSize = 13.sp, color = LightMuted)
                                Text("• The timer starts as soon as you click Next.", fontSize = 13.sp, color = LightMuted)
                            }
                        }
                    }

                    Row(
                        modifier = Modifier.fillMaxWidth(),
                        horizontalArrangement = Arrangement.SpaceBetween,
                        verticalAlignment = Alignment.CenterVertically
                    ) {
                        OutlinedButton(onClick = onBackClick, shape = RoundedCornerShape(8.dp)) {
                            Text("Back")
                        }
                        Button(
                            onClick = { hasStartedExam = true },
                            colors = ButtonDefaults.buttonColors(containerColor = BrandOrange),
                            shape = RoundedCornerShape(8.dp)
                        ) {
                            Text("Next", fontWeight = FontWeight.Bold)
                            Spacer(modifier = Modifier.width(4.dp))
                            Icon(Icons.AutoMirrored.Filled.ArrowForward, contentDescription = "Start", modifier = Modifier.size(16.dp))
                        }
                    }
                }
            }
        } else {
            if (questions.isEmpty()) {
                Box(modifier = Modifier.fillMaxSize(), contentAlignment = Alignment.Center) {
                    Text(
                        text = "No questions found for Assignment ID: $assignmentId",
                        color = Color(0xFF64748B),
                        fontSize = 14.sp,
                        fontWeight = FontWeight.Medium
                    )
                }
} else {
            Box(modifier = Modifier.fillMaxSize().statusBarsPadding().navigationBarsPadding()) {
            Column(modifier = Modifier.fillMaxSize().padding(bottom = 76.dp)) {

                // Exam Header
                Surface(
                    modifier = Modifier.fillMaxWidth(),
                    color = Color.White,
                    shadowElevation = 2.dp
                ) {
                    Row(
                        modifier = Modifier
                            .fillMaxWidth()
                            .padding(horizontal = 14.dp, vertical = 10.dp),
                        horizontalArrangement = Arrangement.SpaceBetween,
                        verticalAlignment = Alignment.CenterVertically
                    ) {
                        IconButton(onClick = {
                            if (hasStartedExam && !isSubmitting) showExitWarning = true else onBackClick()
                        }) {
                            Icon(Icons.AutoMirrored.Filled.ArrowBack, contentDescription = "Back", tint = NavyDark)
                        }

                        Column(modifier = Modifier.weight(1f)) {
                            Text(
                                text = detail?.title ?: "Exam Mode",
                                fontSize = 14.sp,
                                fontWeight = FontWeight.Bold,
                                color = NavyDark,
                                maxLines = 1,
                                overflow = TextOverflow.Ellipsis
                            )
                            Text(
                                text = "${detail?.courseName ?: "Course"} • $totalQuestions Questions",
                                fontSize = 10.sp,
                                color = LightMuted
                            )
                        }

                        // Timer Badge
                        Surface(
                            shape = RoundedCornerShape(8.dp),
                            color = OrangeBg,
                            border = BorderStroke(1.dp, OrangeBorder)
                        ) {
                            Row(
                                modifier = Modifier.padding(horizontal = 10.dp, vertical = 6.dp),
                                verticalAlignment = Alignment.CenterVertically
                            ) {
                                Icon(Icons.Default.Schedule, contentDescription = "Timer", tint = BrandOrange, modifier = Modifier.size(14.dp))
                                Spacer(modifier = Modifier.width(4.dp))
                                val minutes = remainingSeconds / 60
                                val seconds = remainingSeconds % 60
                                Text(
                                    text = String.format(Locale.US, "%02d:%02d", minutes, seconds),
                                    fontSize = 12.sp,
                                    fontWeight = FontWeight.Bold,
                                    color = BrandOrange
                                )
                            }
                        }

                        Spacer(modifier = Modifier.width(8.dp))

                        // Finish Button
                        Button(
                            onClick = { showSubmitDialog = true },
                            colors = ButtonDefaults.buttonColors(containerColor = ProfessionalGreen),
                            shape = RoundedCornerShape(8.dp),
                            contentPadding = PaddingValues(horizontal = 12.dp, vertical = 6.dp)
                        ) {
                            Text("FINISH", fontSize = 11.sp, fontWeight = FontWeight.Bold, color = Color.White)
                        }
                    }
                }

                // Top Progress Bar
                LinearProgressIndicator(
                    progress = { ((currentQIndex + 1) / totalQuestions.toFloat()).coerceIn(0f, 1f) },
                    modifier = Modifier
                        .fillMaxWidth()
                        .height(3.dp),
                    color = BrandOrange,
                    trackColor = LightBorder
                )

                // Questions Dots Palette Row
                Surface(
                    modifier = Modifier.fillMaxWidth(),
                    color = Color.White,
                    shadowElevation = 1.dp
                ) {
                    LazyRow(
                        modifier = Modifier
                            .fillMaxWidth()
                            .padding(horizontal = 14.dp, vertical = 8.dp),
                        horizontalArrangement = Arrangement.spacedBy(8.dp),
                        verticalAlignment = Alignment.CenterVertically
                    ) {
                        itemsIndexed(questions) { index, q ->
                            val isCurrent = (index == currentQIndex)
                            val pillKey = if (q.id > 0) q.id.toString() else "q_$index"
                            val isAnswered = studentAnswers.containsKey(pillKey)

                            Box(
                                modifier = Modifier
                                    .size(32.dp)
                                    .clip(RoundedCornerShape(8.dp))
                                    .background(
                                        when {
                                            isCurrent -> BrandOrange
                                            isAnswered -> ProfessionalGreen
                                            else -> Color(0xFFF8F9FC)
                                        }
                                    )
                                    .clickable { currentQIndex = index },
                                contentAlignment = Alignment.Center
                            ) {
                                Text(
                                    text = "${index + 1}",
                                    fontSize = 12.sp,
                                    fontWeight = FontWeight.Bold,
                                    color = if (isCurrent || isAnswered) Color.White else LightMuted
                                )
                            }
                        }
                    }
                }

                // Active Question Card Body
                if (questions.isNotEmpty()) {
                    val activeQ = questions[currentQIndex.coerceIn(0, questions.size - 1)]
                    val qKey = if (activeQ.id > 0) activeQ.id.toString() else "q_$currentQIndex"
                    val activeAnswer = studentAnswers[qKey] ?: ""
                    val isDescriptive = activeQ.type.lowercase() == "descriptive"

                    if (questions.isEmpty()) {
                Box(modifier = Modifier.fillMaxSize(), contentAlignment = Alignment.Center) {
                    Text(
                        text = "No questions found for Assignment ID: $assignmentId",
                        color = Color(0xFF64748B),
                        fontSize = 14.sp,
                        fontWeight = FontWeight.Medium
                    )
                }
} else {
            Column(
                        modifier = Modifier
                            .weight(1f)
                            .padding(16.dp)
                            .verticalScroll(rememberScrollState()),
                        verticalArrangement = Arrangement.spacedBy(14.dp)
                    ) {
                        Card(
                            modifier = Modifier.fillMaxWidth(),
                            shape = RoundedCornerShape(14.dp),
                            colors = CardDefaults.cardColors(containerColor = Color.White),
                            border = BorderStroke(1.dp, LightBorder)
                        ) {
                            if (questions.isEmpty()) {
                Box(modifier = Modifier.fillMaxSize(), contentAlignment = Alignment.Center) {
                    Text(
                        text = "No questions found for Assignment ID: $assignmentId",
                        color = Color(0xFF64748B),
                        fontSize = 14.sp,
                        fontWeight = FontWeight.Medium
                    )
                }
} else {
            Column(modifier = Modifier.padding(18.dp)) {

                                // Question Header
                                Row(
                                    modifier = Modifier.fillMaxWidth(),
                                    horizontalArrangement = Arrangement.SpaceBetween,
                                    verticalAlignment = Alignment.CenterVertically
                                ) {
                                    Surface(
                                        shape = RoundedCornerShape(100.dp),
                                        color = if (isDescriptive) PurpleBg else OrangeBg,
                                        border = BorderStroke(1.dp, if (isDescriptive) Color(0x337C3AED) else OrangeBorder)
                                    ) {
                                        Text(
                                            text = if (isDescriptive) "DESCRIPTIVE" else "MCQ",
                                            fontSize = 9.sp,
                                            fontWeight = FontWeight.Bold,
                                            color = if (isDescriptive) PurpleAccent else BrandOrange,
                                            modifier = Modifier.padding(horizontal = 8.dp, vertical = 3.dp)
                                        )
                                    }

                                    Text(
                                        text = "Question ${currentQIndex + 1} of $totalQuestions • ${activeQ.marks} pts",
                                        fontSize = 11.sp,
                                        fontWeight = FontWeight.Bold,
                                        color = LightMuted
                                    )
                                }

                                Spacer(modifier = Modifier.height(12.dp))

                                // Question Text
                                Text(
                                    text = activeQ.question ?: "Question text",
                                    fontSize = 15.sp,
                                    fontWeight = FontWeight.Bold,
                                    color = NavyDark,
                                    lineHeight = 22.sp
                                )

                                Spacer(modifier = Modifier.height(16.dp))

                                // MCQ Options or Descriptive Text Field
                                if (!isDescriptive && activeQ.options.isNotEmpty()) {
                                    Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                                        activeQ.options.forEach { (key, optionText) ->
                                            val isSelected = activeAnswer.equals(key, ignoreCase = true)

                                            Surface(
                                                modifier = Modifier
                                                    .fillMaxWidth()
                                                    .clickable {
                                                        studentAnswers[qKey] = key
                                                    },
                                                shape = RoundedCornerShape(10.dp),
                                                color = if (isSelected) OrangeBg else Color(0xFFF8F9FC),
                                                border = BorderStroke(1.dp, if (isSelected) BrandOrange else LightBorder)
                                            ) {
                                                Row(
                                                    modifier = Modifier
                                                        .fillMaxWidth()
                                                        .padding(12.dp),
                                                    verticalAlignment = Alignment.CenterVertically
                                                ) {
                                                    Box(
                                                        modifier = Modifier
                                                            .size(28.dp)
                                                            .clip(RoundedCornerShape(6.dp))
                                                            .background(if (isSelected) BrandOrange else Color.White),
                                                        contentAlignment = Alignment.Center
                                                    ) {
                                                        Text(
                                                            text = key,
                                                            fontSize = 11.sp,
                                                            fontWeight = FontWeight.Bold,
                                                            color = if (isSelected) Color.White else LightMuted
                                                        )
                                                    }

                                                    Spacer(modifier = Modifier.width(12.dp))

                                                    Text(
                                                        text = optionText,
                                                        fontSize = 13.sp,
                                                        color = NavyDark,
                                                        modifier = Modifier.weight(1f)
                                                    )

                                                    if (isSelected) {
                                                        Icon(Icons.Default.CheckCircle, contentDescription = null, tint = BrandOrange, modifier = Modifier.size(18.dp))
                                                    }
                                                }
                                            }
                                        }
                                    }
} else if (activeQ.type.equals("coding", ignoreCase = true)) {
                                    var isRunningCode by remember(qKey) { mutableStateOf(false) }
                                    var runResultText by remember(qKey) { mutableStateOf<String?>(null) }

                                    Column(verticalArrangement = Arrangement.spacedBy(10.dp)) {
                                        Text(
                                            text = "Language: ${(activeQ.language ?: "python").uppercase()}",
                                            fontSize = 12.sp,
                                            fontWeight = FontWeight.Bold,
                                            color = BrandOrange
                                        )
                                        OutlinedTextField(
                                            value = activeAnswer,
                                            onValueChange = { studentAnswers[qKey] = it },
                                            placeholder = { Text("// Write your code here...", fontSize = 12.sp, color = LightMuted) },
                                            textStyle = androidx.compose.ui.text.TextStyle(
                                                fontFamily = androidx.compose.ui.text.font.FontFamily.Monospace,
                                                fontSize = 12.sp,
                                                color = NavyDark
                                            ),
                                            modifier = Modifier
                                                .fillMaxWidth()
                                                .height(200.dp),
                                            shape = RoundedCornerShape(10.dp),
                                            colors = OutlinedTextFieldDefaults.colors(
                                                focusedContainerColor = Color(0xFFF8FAFC),
                                                unfocusedContainerColor = Color(0xFFF8FAFC),
                                                focusedBorderColor = BrandOrange,
                                                unfocusedBorderColor = LightBorder
                                            )
                                        )
                                        Button(
                                            onClick = {
                                                if (!isRunningCode && activeAnswer.isNotBlank()) {
                                                    isRunningCode = true
                                                    runResultText = "Running sample test cases..."
                                                    coroutineScope.launch {
                                                        try {
                                                            val r = ApiClient.apiService.runCode(
                                                                RunCodeRequest(
                                                                    questionId = activeQ.id,
                                                                    language = activeQ.language ?: "python",
                                                                    sourceCode = activeAnswer
                                                                )
                                                            )
                                                            if (r.isSuccessful && r.body() != null) {
                                                                val body = r.body()!!
                                                                runResultText = if (body.total > 0) {
                                                                    "Passed ${body.passed} / ${body.total} sample test cases"
                                                                } else {
                                                                    body.stderr?.takeIf { it.isNotBlank() } ?: (body.stdout ?: "Executed")
                                                                }
                                                            } else {
                                                                runResultText = "Run failed: HTTP ${r.code()}"
                                                            }
                                                        } catch (e: Exception) {
                                                            runResultText = "Error: ${e.localizedMessage ?: "Failed"}"
                                                        } finally {
                                                            isRunningCode = false
                                                        }
                                                    }
                                                }
                                            },
                                            enabled = !isRunningCode,
                                            colors = ButtonDefaults.buttonColors(containerColor = NavyDark),
                                            shape = RoundedCornerShape(8.dp)
                                        ) {
                                            Text(if (isRunningCode) "Running..." else "Run Code", fontSize = 12.sp, fontWeight = FontWeight.Bold)
                                        }
                                        if (runResultText != null) {
                                            Surface(
                                                shape = RoundedCornerShape(8.dp),
                                                color = Color(0xFFF1F5F9),
                                                border = BorderStroke(1.dp, LightBorder)
                                            ) {
                                                Text(
                                                    text = runResultText ?: "",
                                                    fontSize = 12.sp,
                                                    color = NavyDark,
                                                    modifier = Modifier.fillMaxWidth().padding(10.dp)
                                                )
                                            }
                                        }
                                    }
                                } else if (activeQ.type.equals("descriptive", ignoreCase = true) && activeQ.allowCodeFiles == 1) {
                                    // Multi-file code/project editor for descriptive question
                                    val filesList = remember(qKey) {
                                        mutableStateListOf<Pair<String, String>>("main.txt" to "")
                                    }
                                    var selectedFileIdx by remember(qKey) { mutableIntStateOf(0) }
                                    var newFileName by remember(qKey) { mutableStateOf("") }

                                    fun syncFilesToAnswer() {
                                        val jsonArr = org.json.JSONArray()
                                        filesList.forEach { (fname, fcontent) ->
                                            val obj = org.json.JSONObject()
                                            obj.put("name", fname)
                                            obj.put("content", fcontent)
                                            jsonArr.put(obj)
                                        }
                                        studentAnswers[qKey] = jsonArr.toString()
                                    }

                                    Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                                        Text("Multi-File Project Folder", fontSize = 12.sp, fontWeight = FontWeight.Bold, color = BrandOrange)
                                        Row(
                                            modifier = Modifier.fillMaxWidth(),
                                            horizontalArrangement = Arrangement.spacedBy(8.dp),
                                            verticalAlignment = Alignment.CenterVertically
                                        ) {
                                            OutlinedTextField(
                                                value = newFileName,
                                                onValueChange = { newFileName = it },
                                                placeholder = { Text("e.g. app.py", fontSize = 12.sp) },
                                                singleLine = true,
                                                modifier = Modifier.weight(1f)
                                            )
                                            Button(
                                                onClick = {
                                                    val clean = newFileName.trim()
                                                    if (clean.isNotEmpty()) {
                                                        filesList.add(clean to "")
                                                        selectedFileIdx = filesList.lastIndex
                                                        newFileName = ""
                                                        syncFilesToAnswer()
                                                    }
                                                },
                                                colors = ButtonDefaults.buttonColors(containerColor = NavyDark),
                                                shape = RoundedCornerShape(8.dp)
                                            ) {
                                                Text("+ File", fontSize = 12.sp)
                                            }
                                        }
                                        LazyRow(horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                                            itemsIndexed(filesList) { fIdx, (fname, _) ->
                                                val isSel = fIdx == selectedFileIdx
                                                Surface(
                                                    modifier = Modifier.clickable { selectedFileIdx = fIdx },
                                                    shape = RoundedCornerShape(6.dp),
                                                    color = if (isSel) BrandOrange else Color(0xFFF1F5F9),
                                                    border = BorderStroke(1.dp, if (isSel) BrandOrange else LightBorder)
                                                ) {
                                                    Text(
                                                        text = fname,
                                                        fontSize = 11.sp,
                                                        fontWeight = FontWeight.Bold,
                                                        color = if (isSel) Color.White else NavyDark,
                                                        modifier = Modifier.padding(horizontal = 10.dp, vertical = 6.dp)
                                                    )
                                                }
                                            }
                                        }
                                        val curFile = filesList.getOrNull(selectedFileIdx)
                                        if (curFile != null) {
                                            OutlinedTextField(
                                                value = curFile.second,
                                                onValueChange = { updated ->
                                                    filesList[selectedFileIdx] = curFile.first to updated
                                                    syncFilesToAnswer()
                                                },
                                                placeholder = { Text("Write code or content for ${curFile.first}...", fontSize = 12.sp, color = LightMuted) },
                                                textStyle = androidx.compose.ui.text.TextStyle(
                                                    fontFamily = androidx.compose.ui.text.font.FontFamily.Monospace,
                                                    fontSize = 12.sp,
                                                    color = NavyDark
                                                ),
                                                modifier = Modifier
                                                    .fillMaxWidth()
                                                    .height(180.dp),
                                                shape = RoundedCornerShape(10.dp),
                                                colors = OutlinedTextFieldDefaults.colors(
                                                    focusedContainerColor = Color(0xFFF8FAFC),
                                                    unfocusedContainerColor = Color(0xFFF8FAFC),
                                                    focusedBorderColor = BrandOrange,
                                                    unfocusedBorderColor = LightBorder
                                                )
                                            )
                                        }
                                    }
} else {
                                    // Descriptive Multiline Text Area
                                    OutlinedTextField(
                                        value = activeAnswer,
                                        onValueChange = { studentAnswers[qKey] = it },
                                        placeholder = { Text("Write your answer here in detail...", fontSize = 13.sp, color = LightMuted) },
                                        modifier = Modifier
                                            .fillMaxWidth()
                                            .height(160.dp),
                                        shape = RoundedCornerShape(10.dp),
                                        colors = OutlinedTextFieldDefaults.colors(
                                            focusedContainerColor = Color.White,
                                            unfocusedContainerColor = Color(0xFFF8F9FC),
                                            focusedBorderColor = BrandOrange,
                                            unfocusedBorderColor = LightBorder
                                        )
                                    )
                                }
                            }
                        }
                    }
                }

                }
                }
                }

                // Bottom Footer Navigation Bar
                Surface(
                    modifier = Modifier.fillMaxWidth().align(Alignment.BottomCenter),
                    color = Color.White,
                    shadowElevation = 8.dp
                ) {
                    Row(
                        modifier = Modifier
                            .fillMaxWidth()
                            .navigationBarsPadding()
                            .padding(horizontal = 16.dp, vertical = 10.dp),
                        horizontalArrangement = Arrangement.SpaceBetween,
                        verticalAlignment = Alignment.CenterVertically
                    ) {
                        Text(
                            text = "$answeredCount / $totalQuestions answered",
                            fontSize = 12.sp,
                            fontWeight = FontWeight.Bold,
                            color = LightMuted
                        )

                        Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                            if (currentQIndex > 0) {
                                OutlinedButton(
                                    onClick = { currentQIndex -= 1 },
                                    shape = RoundedCornerShape(8.dp),
                                    border = BorderStroke(1.dp, LightBorder)
                                ) {
                                    Icon(Icons.AutoMirrored.Filled.ArrowBack, contentDescription = "Back", modifier = Modifier.size(14.dp))
                                    Spacer(modifier = Modifier.width(4.dp))
                                    Text("Back", fontSize = 12.sp)
                                }
                            }

                            if (currentQIndex < totalQuestions - 1) {
                                Button(
                                    onClick = {
                                        val curQ = questions.getOrNull(currentQIndex)
                                        val curKey = if ((curQ?.id ?: 0) > 0) curQ!!.id.toString() else "q_$currentQIndex"
                                        val curCode = studentAnswers[curKey] ?: ""
                                        if (curQ != null && curQ.type.equals("coding", ignoreCase = true) && curQ.enableTestCases == 1) {
                                            coroutineScope.launch {
                                                try {
                                                    val r = ApiClient.apiService.runCode(
                                                        RunCodeRequest(
                                                            questionId = curQ.id,
                                                            language = curQ.language ?: "python",
                                                            sourceCode = curCode
                                                        )
                                                    )
                                                    val b = r.body()
                                                    if (r.isSuccessful && b != null && (b.total == 0 || b.passed == b.total)) {
                                                        currentQIndex += 1
                                                    }
                                                } catch (_: Exception) { }
                                            }
                                        } else {
                                            currentQIndex += 1
                                        }
                                    },
                                    colors = ButtonDefaults.buttonColors(containerColor = BrandOrange),
                                    shape = RoundedCornerShape(8.dp)
                                ) {
                                    Text("Next", fontSize = 12.sp, fontWeight = FontWeight.Bold)
                                    Spacer(modifier = Modifier.width(4.dp))
                                    Icon(Icons.AutoMirrored.Filled.ArrowForward, contentDescription = "Next", modifier = Modifier.size(14.dp))
                                }
} else {
                                Button(
                                    onClick = { showSubmitDialog = true },
                                    colors = ButtonDefaults.buttonColors(containerColor = ProfessionalGreen),
                                    shape = RoundedCornerShape(8.dp)
                                ) {
                                    Icon(Icons.AutoMirrored.Filled.Send, contentDescription = "Submit", modifier = Modifier.size(14.dp))
                                    Spacer(modifier = Modifier.width(4.dp))
                                    Text("SUBMIT", fontSize = 12.sp, fontWeight = FontWeight.Bold)
                                }
                            }
                        }
                    }
                }
            }
        }

        // Submit Confirmation Dialog
        if (showExitWarning) {
            AlertDialog(
                onDismissRequest = { showExitWarning = false },
                title = { Text("Leave Exam?", fontWeight = FontWeight.Bold, color = Color(0xFFDC2626)) },
                text = {
                    Text(
                        "If you go back now, your exam will be submitted automatically. Do you wish to submit and exit?",
                        fontSize = 13.sp
                    )
                },
                confirmButton = {
                    Button(
                        onClick = {
                            showExitWarning = false
                            isSubmitting = true
                            onSubmitted()
                        },
                        colors = ButtonDefaults.buttonColors(containerColor = Color(0xFFDC2626))
                    ) {
                        Text("Submit & Exit")
                    }
                },
                dismissButton = {
                    TextButton(onClick = { showExitWarning = false }) {
                        Text("Continue Exam", color = LightMuted)
                    }
                }
            )
        }

        if (showCheatWarning) {
            AlertDialog(
                onDismissRequest = { showCheatWarning = false },
                title = { Text("Exam Security Warning", fontWeight = FontWeight.Bold, color = Color(0xFFDC2626)) },
                text = {
                    Text(
                        "Leaving the exam screen is not permitted. Violation $cheatCount of 3 recorded. At 3 violations, your exam will be auto-submitted.",
                        fontSize = 13.sp
                    )
                },
                confirmButton = {
                    Button(
                        onClick = { showCheatWarning = false },
                        colors = ButtonDefaults.buttonColors(containerColor = BrandOrange)
                    ) {
                        Text("I Understand")
                    }
                }
            )
        }

        if (showSubmitDialog) {
            AlertDialog(
                onDismissRequest = { showSubmitDialog = false },
                title = { Text("Submit Exam?", fontWeight = FontWeight.Bold, color = NavyDark) },
                text = {
                    Column {
                        Text("Are you sure you want to submit your answers? You cannot change them afterwards.", fontSize = 13.sp, color = LightMuted)
                        Spacer(modifier = Modifier.height(10.dp))
                        Text("Answered: $answeredCount of $totalQuestions", fontSize = 12.sp, fontWeight = FontWeight.Bold, color = ProfessionalGreen)
                        Text("Skipped: ${totalQuestions - answeredCount}", fontSize = 12.sp, fontWeight = FontWeight.Bold, color = BrandOrange)
                    }
                },
                confirmButton = {
                    Button(
                        onClick = {
                            showSubmitDialog = false
                            isSubmitting = true
                            coroutineScope.launch {
                                try {
                                    ApiClient.apiService.submitAssignment(
                                        AssignmentSubmitRequest(
                                            studentId = studentId,
                                            assignmentId = assignmentId,
                                            answers = studentAnswers.toMap()
                                        )
                                    )
                                } catch (_: Exception) {}
                                isSubmitting = false
                                onSubmitted()
                            }
                        },
                        colors = ButtonDefaults.buttonColors(containerColor = ProfessionalGreen)
                    ) {
                        Text("Yes, Submit Now", color = Color.White, fontWeight = FontWeight.Bold)
                    }
                },
                dismissButton = {
                    TextButton(onClick = { showSubmitDialog = false }) {
                        Text("Review Questions", color = LightMuted)
                    }
                }
            )
        }
        }
    }
}

@Preview(showBackground = true)
@Composable
fun AssignmentAttemptPreview() {
    IONOXELMSTheme {
        AssignmentAttemptScreen()
    }
}
