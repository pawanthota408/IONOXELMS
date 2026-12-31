package com.Ionoxetechlms.ui.certificates

import android.annotation.SuppressLint
import android.app.DownloadManager
import android.content.Context
import android.content.Intent
import android.net.Uri
import android.os.Environment
import android.webkit.WebChromeClient
import android.webkit.WebResourceError
import android.webkit.WebResourceRequest
import android.webkit.WebView
import android.webkit.WebViewClient
import android.widget.Toast
import androidx.activity.compose.BackHandler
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
import androidx.compose.foundation.layout.navigationBarsPadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.statusBarsPadding
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.filled.ArrowBack
import androidx.compose.material.icons.filled.BrokenImage
import androidx.compose.material.icons.filled.CheckCircle
import androidx.compose.material.icons.filled.Close
import androidx.compose.material.icons.filled.Download
import androidx.compose.material.icons.filled.Fullscreen
import androidx.compose.material.icons.filled.OpenInBrowser
import androidx.compose.material.icons.filled.Refresh
import androidx.compose.material.icons.filled.Share
import androidx.compose.material.icons.filled.WorkspacePremium
import androidx.compose.material3.Button
import androidx.compose.material3.ButtonDefaults
import androidx.compose.material3.Card
import androidx.compose.material3.CardDefaults
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.Scaffold
import androidx.compose.material3.Surface
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.tooling.preview.Preview
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.compose.ui.viewinterop.AndroidView
import androidx.compose.ui.window.Dialog
import androidx.compose.ui.window.DialogProperties
import com.Ionoxetechlms.data.api.ApiClient
import com.Ionoxetechlms.data.api.CertificateItem
import com.Ionoxetechlms.data.api.CertificateResponse
import com.Ionoxetechlms.ui.dashboard.DashboardBottomNavigation
import com.Ionoxetechlms.ui.theme.IONOXELMSTheme
import com.Ionoxetechlms.ui.theme.LightGreenSoft
import com.Ionoxetechlms.ui.theme.ProfessionalGreen

val BrandOrange = Color(0xFFF97316)
val OrangeBg = Color(0xFFFFF7ED)
val NavyDark = Color(0xFF0F172A)
val LightMuted = Color(0xFF94A3B8)

/**
 * Student Certificates Screen in Jetpack Compose
 * Replicates web 'certificates.php' with:
 * 1. Image preview loading in-app
 * 2. ONLY 2 Buttons per card (Full Screen View & Download)
 * 3. Full Screen View with Ref ID, Share, Download, and Close buttons
 * 4. In-App DownloadManager integration
 */
@Composable
fun CertificatesScreen(
    studentId: Int = 2,
    onBackClick: () -> Unit = {}
) {
    val context = LocalContext.current
    var isLoading by remember { mutableStateOf(true) }
    var certificatesData by remember { mutableStateOf<CertificateResponse?>(null) }
    var selectedFullScreenCertificate by remember { mutableStateOf<CertificateItem?>(null) }

    // System Back Handler
    BackHandler {
        onBackClick()
    }

    LaunchedEffect(studentId) {
        try {
            val res = ApiClient.apiService.getCertificates(studentId)
            if (res.isSuccessful && res.body() != null) {
                certificatesData = res.body()
            }
        } catch (_: Exception) {
            // Mock Fallback if network offline
            certificatesData = CertificateResponse(
                status = "success",
                total = 1,
                certificates = listOf(
                    CertificateItem(
                        certificateId = "IN-2026032408",
                        certificateName = "Mini Project Completion Certificate",
                        courseTitle = "Artificial Intelligence & Machine Learning",
                        imageUrl = "https://ionox.in/lms/uploads/certificates/2_IN-2026032408.png",
                        issuedAt = "24 Mar 2026"
                    )
                )
            )
        } finally {
            isLoading = false
        }
    }

    val certList = certificatesData?.certificates ?: emptyList()

    Scaffold(
        bottomBar = {
            DashboardBottomNavigation(
                selectedTab = 4,
                pendingTasks = 0,
                onTabSelected = { onBackClick() }
            )
        }
    ) { innerPadding ->
        Surface(
            modifier = Modifier
                .fillMaxSize()
                .padding(innerPadding),
            color = Color(0xFFF1F3F8)
        ) {
            Column(modifier = Modifier.fillMaxSize()) {

                // Navigation Topbar
                Surface(
                    modifier = Modifier.fillMaxWidth(),
                    color = Color.White,
                    shadowElevation = 2.dp
                ) {
                    Row(
                        modifier = Modifier
                            .fillMaxWidth()
                            .padding(horizontal = 12.dp, vertical = 10.dp),
                        verticalAlignment = Alignment.CenterVertically
                    ) {
                        IconButton(onClick = onBackClick) {
                            Icon(
                                imageVector = Icons.AutoMirrored.Filled.ArrowBack,
                                contentDescription = "Back",
                                tint = NavyDark
                            )
                        }
                        Spacer(modifier = Modifier.width(4.dp))
                        Text(
                            text = "Certificates & Credentials",
                            fontSize = 17.sp,
                            fontWeight = FontWeight.Bold,
                            color = NavyDark
                        )
                    }
                }

                // Hero Banner
                Box(
                    modifier = Modifier
                        .fillMaxWidth()
                        .padding(horizontal = 16.dp, vertical = 12.dp)
                        .background(
                            brush = androidx.compose.ui.graphics.Brush.horizontalGradient(
                                colors = listOf(Color(0xFF4F46E5), Color(0xFF7C3AED), Color(0xFFF97316))
                            ),
                            shape = RoundedCornerShape(18.dp)
                        )
                        .padding(18.dp)
                ) {
                    Column(verticalArrangement = Arrangement.spacedBy(4.dp)) {
                        Text(
                            text = "VERIFIED CREDENTIALS",
                            fontSize = 10.sp,
                            fontWeight = FontWeight.Bold,
                            color = Color.White.copy(alpha = 0.85f),
                            letterSpacing = 1.sp
                        )
                        Text(
                            text = "My Certificates",
                            fontSize = 20.sp,
                            fontWeight = FontWeight.ExtraBold,
                            color = Color.White
                        )
                        Text(
                            text = "${certList.size} Earned Certificate${if (certList.size == 1) "" else "s"}",
                            fontSize = 12.sp,
                            color = Color.White.copy(alpha = 0.9f)
                        )
                    }
                }

                if (isLoading) {
                    Box(
                        modifier = Modifier.fillMaxSize(),
                        contentAlignment = Alignment.Center
                    ) {
                        CircularProgressIndicator(color = ProfessionalGreen)
                    }
                } else {
                    LazyColumn(
                        modifier = Modifier.fillMaxSize(),
                        contentPadding = PaddingValues(16.dp),
                        verticalArrangement = Arrangement.spacedBy(16.dp)
                    ) {
                        // Credentials Banner Card
                        item {
                            Card(
                                modifier = Modifier.fillMaxWidth(),
                                shape = RoundedCornerShape(14.dp),
                                colors = CardDefaults.cardColors(containerColor = Color.White),
                                border = BorderStroke(1.dp, Color(0xFFE2E8F0))
                            ) {
                                Row(
                                    modifier = Modifier
                                        .fillMaxWidth()
                                        .padding(18.dp),
                                    verticalAlignment = Alignment.CenterVertically
                                ) {
                                    Box(
                                        modifier = Modifier
                                            .size(46.dp)
                                            .clip(RoundedCornerShape(12.dp))
                                            .background(OrangeBg),
                                        contentAlignment = Alignment.Center
                                    ) {
                                        Icon(
                                            imageVector = Icons.Default.WorkspacePremium,
                                            contentDescription = null,
                                            tint = BrandOrange,
                                            modifier = Modifier.size(24.dp)
                                        )
                                    }

                                    Spacer(modifier = Modifier.width(14.dp))

                                    Column(modifier = Modifier.weight(1f)) {
                                        Text(
                                            text = "Professional Credentials",
                                            fontSize = 17.sp,
                                            fontWeight = FontWeight.Bold,
                                            color = NavyDark
                                        )
                                        Spacer(modifier = Modifier.height(2.dp))
                                        Text(
                                            text = "Access, view in full screen, share and download your verified certificates.",
                                            fontSize = 11.sp,
                                            color = LightMuted
                                        )
                                    }
                                }
                            }
                        }

                        // Certificates List
                        if (certList.isEmpty()) {
                            item {
                                Card(
                                    modifier = Modifier.fillMaxWidth(),
                                    shape = RoundedCornerShape(12.dp),
                                    colors = CardDefaults.cardColors(containerColor = Color.White)
                                ) {
                                    Text(
                                        text = "No certificates issued yet.",
                                        fontSize = 13.sp,
                                        color = LightMuted,
                                        modifier = Modifier.padding(24.dp)
                                    )
                                }
                            }
                        } else {
                            items(certList) { cert ->
                                CertificateCard(
                                    item = cert,
                                    onFullScreenClick = {
                                        selectedFullScreenCertificate = cert
                                    },
                                    onDownloadClick = {
                                        downloadCertificate(context, cert)
                                    }
                                )
                            }
                        }
                    }
                }
            }
        }

        // Full Screen Image Viewer Modal (Redesigned)
        selectedFullScreenCertificate?.let { cert ->
            FullScreenCertificateDialog(
                cert = cert,
                onDismiss = { selectedFullScreenCertificate = null },
                onShare = { shareCertificate(context, cert) },
                onDownload = { downloadCertificate(context, cert) },
                onOpenInBrowser = {
                    val url = cert.imageUrl
                    if (!url.isNullOrBlank()) {
                        try {
                            context.startActivity(Intent(Intent.ACTION_VIEW, Uri.parse(url)))
                        } catch (_: Exception) {
                            Toast.makeText(context, "Unable to open URL", Toast.LENGTH_SHORT).show()
                        }
                    }
                }
            )
        }
    }
}

@Composable
private fun FullScreenCertificateDialog(
    cert: CertificateItem,
    onDismiss: () -> Unit,
    onShare: () -> Unit,
    onDownload: () -> Unit,
    onOpenInBrowser: () -> Unit
) {
    Dialog(
        onDismissRequest = onDismiss,
        properties = DialogProperties(
            usePlatformDefaultWidth = false,
            decorFitsSystemWindows = false
        )
    ) {
        Surface(
            modifier = Modifier.fillMaxSize(),
            color = Color(0xFF060B18)
        ) {
            Column(
                modifier = Modifier
                    .fillMaxSize()
                    .statusBarsPadding()
                    .navigationBarsPadding()
            ) {
                // Redesigned Top Toolbar
                Surface(
                    modifier = Modifier.fillMaxWidth(),
                    color = Color(0xFF0F172A),
                    shadowElevation = 4.dp
                ) {
                    Row(
                        modifier = Modifier
                            .fillMaxWidth()
                            .padding(horizontal = 12.dp, vertical = 12.dp),
                        verticalAlignment = Alignment.CenterVertically
                    ) {
                        // Back / Close button on the left
                        IconButton(
                            onClick = onDismiss,
                            modifier = Modifier
                                .size(40.dp)
                                .background(Color.White.copy(alpha = 0.08f), CircleShape)
                        ) {
                            Icon(
                                imageVector = Icons.Default.Close,
                                contentDescription = "Close",
                                tint = Color.White,
                                modifier = Modifier.size(20.dp)
                            )
                        }

                        Spacer(modifier = Modifier.width(12.dp))

                        Column(modifier = Modifier.weight(1f)) {
                            Row(
                                verticalAlignment = Alignment.CenterVertically,
                                horizontalArrangement = Arrangement.spacedBy(6.dp)
                            ) {
                                Text(
                                    text = "Ref: ${cert.certificateId ?: "IN-000"}",
                                    fontSize = 13.sp,
                                    fontWeight = FontWeight.Bold,
                                    color = BrandOrange,
                                    maxLines = 1,
                                    overflow = TextOverflow.Ellipsis
                                )
                                Surface(
                                    shape = RoundedCornerShape(100.dp),
                                    color = ProfessionalGreen.copy(alpha = 0.2f)
                                ) {
                                    Row(
                                        modifier = Modifier.padding(horizontal = 6.dp, vertical = 2.dp),
                                        verticalAlignment = Alignment.CenterVertically
                                    ) {
                                        Icon(
                                            imageVector = Icons.Default.CheckCircle,
                                            contentDescription = null,
                                            tint = Color(0xFF4ADE80),
                                            modifier = Modifier.size(10.dp)
                                        )
                                        Spacer(modifier = Modifier.width(3.dp))
                                        Text(
                                            text = "Verified",
                                            fontSize = 9.sp,
                                            fontWeight = FontWeight.SemiBold,
                                            color = Color(0xFF4ADE80)
                                        )
                                    }
                                }
                            }
                            Spacer(modifier = Modifier.height(2.dp))
                            Text(
                                text = cert.certificateName ?: "Course Completion Certificate",
                                fontSize = 12.sp,
                                color = Color.White.copy(alpha = 0.78f),
                                maxLines = 1,
                                overflow = TextOverflow.Ellipsis
                            )
                        }

                        Spacer(modifier = Modifier.width(8.dp))

                        // Open in Browser quick action
                        if (!cert.imageUrl.isNullOrBlank()) {
                            IconButton(
                                onClick = onOpenInBrowser,
                                modifier = Modifier
                                    .size(40.dp)
                                    .background(Color.White.copy(alpha = 0.08f), CircleShape)
                            ) {
                                Icon(
                                    imageVector = Icons.Default.OpenInBrowser,
                                    contentDescription = "Open in Browser",
                                    tint = Color.White,
                                    modifier = Modifier.size(20.dp)
                                )
                            }
                        }
                    }
                }

                // Certificate Preview Canvas
                Box(
                    modifier = Modifier
                        .weight(1f)
                        .fillMaxWidth()
                        .padding(horizontal = 16.dp, vertical = 20.dp),
                    contentAlignment = Alignment.Center
                ) {
                    Surface(
                        modifier = Modifier.fillMaxSize(),
                        shape = RoundedCornerShape(16.dp),
                        color = Color(0xFF0F172A),
                        border = BorderStroke(1.dp, Color.White.copy(alpha = 0.1f))
                    ) {
                        if (!cert.imageUrl.isNullOrBlank()) {
                            CertificateImageView(
                                imageUrl = cert.imageUrl,
                                modifier = Modifier.fillMaxSize(),
                                fallbackContent = { onRetry ->
                                    CertificateFallbackPreview(
                                        cert = cert,
                                        onRetry = onRetry,
                                        onOpenInBrowser = onOpenInBrowser
                                    )
                                }
                            )
                        } else {
                            CertificateFallbackPreview(
                                cert = cert,
                                onRetry = null,
                                onOpenInBrowser = null
                            )
                        }
                    }
                }

                // Bottom Details & Actions Sheet
                Surface(
                    modifier = Modifier.fillMaxWidth(),
                    color = Color(0xFF0F172A),
                    shape = RoundedCornerShape(topStart = 20.dp, topEnd = 20.dp),
                    shadowElevation = 8.dp
                ) {
                    Column(
                        modifier = Modifier
                            .fillMaxWidth()
                            .padding(horizontal = 16.dp, vertical = 16.dp),
                        verticalArrangement = Arrangement.spacedBy(12.dp)
                    ) {
                        Row(
                            modifier = Modifier.fillMaxWidth(),
                            verticalAlignment = Alignment.CenterVertically
                        ) {
                            Box(
                                modifier = Modifier
                                    .size(40.dp)
                                    .clip(RoundedCornerShape(10.dp))
                                    .background(BrandOrange.copy(alpha = 0.15f)),
                                contentAlignment = Alignment.Center
                            ) {
                                Icon(
                                    imageVector = Icons.Default.WorkspacePremium,
                                    contentDescription = null,
                                    tint = BrandOrange,
                                    modifier = Modifier.size(22.dp)
                                )
                            }
                            Spacer(modifier = Modifier.width(12.dp))
                            Column(modifier = Modifier.weight(1f)) {
                                Text(
                                    text = cert.courseTitle ?: "Course Completion",
                                    fontSize = 14.sp,
                                    fontWeight = FontWeight.Bold,
                                    color = Color.White,
                                    maxLines = 1,
                                    overflow = TextOverflow.Ellipsis
                                )
                                Text(
                                    text = "Issued ${cert.issuedAt ?: "recently"} • Pinch to zoom",
                                    fontSize = 11.sp,
                                    color = Color.White.copy(alpha = 0.6f),
                                    maxLines = 1,
                                    overflow = TextOverflow.Ellipsis
                                )
                            }
                        }

                        Row(
                            modifier = Modifier.fillMaxWidth(),
                            horizontalArrangement = Arrangement.spacedBy(12.dp)
                        ) {
                            OutlinedButton(
                                onClick = onShare,
                                modifier = Modifier
                                    .weight(1f)
                                    .height(46.dp),
                                shape = RoundedCornerShape(12.dp),
                                border = BorderStroke(1.dp, Color.White.copy(alpha = 0.2f)),
                                colors = ButtonDefaults.outlinedButtonColors(contentColor = Color.White)
                            ) {
                                Icon(
                                    imageVector = Icons.Default.Share,
                                    contentDescription = "Share",
                                    modifier = Modifier.size(18.dp)
                                )
                                Spacer(modifier = Modifier.width(8.dp))
                                Text("Share", fontSize = 13.sp, fontWeight = FontWeight.SemiBold)
                            }

                            Button(
                                onClick = onDownload,
                                modifier = Modifier
                                    .weight(1f)
                                    .height(46.dp),
                                shape = RoundedCornerShape(12.dp),
                                colors = ButtonDefaults.buttonColors(containerColor = BrandOrange)
                            ) {
                                Icon(
                                    imageVector = Icons.Default.Download,
                                    contentDescription = "Download",
                                    tint = Color.White,
                                    modifier = Modifier.size(18.dp)
                                )
                                Spacer(modifier = Modifier.width(8.dp))
                                Text("Download", fontSize = 13.sp, fontWeight = FontWeight.Bold, color = Color.White)
                            }
                        }
                    }
                }
            }
        }
    }
}

@Composable
private fun CertificateFallbackPreview(
    cert: CertificateItem,
    onRetry: (() -> Unit)?,
    onOpenInBrowser: (() -> Unit)?
) {
    Column(
        modifier = Modifier
            .fillMaxSize()
            .padding(24.dp),
        verticalArrangement = Arrangement.Center,
        horizontalAlignment = Alignment.CenterHorizontally
    ) {
        Box(
            modifier = Modifier
                .size(64.dp)
                .clip(CircleShape)
                .background(BrandOrange.copy(alpha = 0.15f)),
            contentAlignment = Alignment.Center
        ) {
            Icon(
                imageVector = if (onRetry != null) Icons.Default.BrokenImage else Icons.Default.WorkspacePremium,
                contentDescription = null,
                tint = BrandOrange,
                modifier = Modifier.size(32.dp)
            )
        }
        Spacer(modifier = Modifier.height(16.dp))
        Text(
            text = if (onRetry != null) "Preview couldn't load" else "Certificate Preview Unavailable",
            fontSize = 16.sp,
            fontWeight = FontWeight.Bold,
            color = Color.White
        )
        Spacer(modifier = Modifier.height(6.dp))
        Text(
            text = cert.certificateName ?: "Verified Certificate",
            fontSize = 13.sp,
            color = Color.White.copy(alpha = 0.75f)
        )
        Spacer(modifier = Modifier.height(4.dp))
        Text(
            text = "Ref ID: ${cert.certificateId ?: "IN-000"}",
            fontSize = 11.sp,
            fontWeight = FontWeight.SemiBold,
            color = BrandOrange
        )
        if (onRetry != null || onOpenInBrowser != null) {
            Spacer(modifier = Modifier.height(20.dp))
            Row(horizontalArrangement = Arrangement.spacedBy(10.dp)) {
                if (onRetry != null) {
                    Button(
                        onClick = onRetry,
                        shape = RoundedCornerShape(10.dp),
                        colors = ButtonDefaults.buttonColors(containerColor = BrandOrange)
                    ) {
                        Icon(Icons.Default.Refresh, contentDescription = null, modifier = Modifier.size(16.dp))
                        Spacer(modifier = Modifier.width(6.dp))
                        Text("Retry", fontSize = 12.sp, fontWeight = FontWeight.Bold)
                    }
                }
                if (onOpenInBrowser != null) {
                    OutlinedButton(
                        onClick = onOpenInBrowser,
                        shape = RoundedCornerShape(10.dp),
                        border = BorderStroke(1.dp, Color.White.copy(alpha = 0.25f)),
                        colors = ButtonDefaults.outlinedButtonColors(contentColor = Color.White)
                    ) {
                        Icon(Icons.Default.OpenInBrowser, contentDescription = null, modifier = Modifier.size(16.dp))
                        Spacer(modifier = Modifier.width(6.dp))
                        Text("Open", fontSize = 12.sp, fontWeight = FontWeight.SemiBold)
                    }
                }
            }
        }
    }
}

/**
 * Certificate Card Item with ONLY 2 Buttons:
 * 1. "Full Screen View"
 * 2. "Download"
 */
@Composable
fun CertificateCard(
    item: CertificateItem,
    onFullScreenClick: () -> Unit,
    onDownloadClick: () -> Unit
) {
    Card(
        modifier = Modifier.fillMaxWidth(),
        shape = RoundedCornerShape(14.dp),
        colors = CardDefaults.cardColors(containerColor = Color.White),
        border = BorderStroke(1.dp, Color(0xFFE2E8F0)),
        elevation = CardDefaults.cardElevation(defaultElevation = 2.dp)
    ) {
        Column(modifier = Modifier.fillMaxWidth()) {

            // Certificate Image Preview Banner with Verified Badge
            Box(
                modifier = Modifier
                    .fillMaxWidth()
                    .height(180.dp)
                    .background(Color(0xFF0F172A))
                    .clickable { onFullScreenClick() },
                contentAlignment = Alignment.Center
            ) {
                if (!item.imageUrl.isNullOrBlank()) {
                    CertificateImageView(
                        imageUrl = item.imageUrl,
                        modifier = Modifier.fillMaxSize()
                    )
                } else {
                    Icon(
                        imageVector = Icons.Default.WorkspacePremium,
                        contentDescription = null,
                        tint = BrandOrange,
                        modifier = Modifier.size(48.dp)
                    )
                }

                // Verified Badge (Top Right)
                Surface(
                    shape = RoundedCornerShape(100.dp),
                    color = ProfessionalGreen,
                    modifier = Modifier
                        .align(Alignment.TopEnd)
                        .padding(12.dp)
                ) {
                    Row(
                        modifier = Modifier.padding(horizontal = 10.dp, vertical = 4.dp),
                        verticalAlignment = Alignment.CenterVertically
                    ) {
                        Icon(Icons.Default.CheckCircle, contentDescription = null, tint = Color.White, modifier = Modifier.size(10.dp))
                        Spacer(modifier = Modifier.width(4.dp))
                        Text(text = "VERIFIED", fontSize = 9.sp, fontWeight = FontWeight.Bold, color = Color.White)
                    }
                }
            }

            // Body
            Column(modifier = Modifier.padding(16.dp)) {
                // Ref ID
                Text(
                    text = "Ref ID: ${item.certificateId ?: "IN-000"}",
                    fontSize = 11.sp,
                    fontWeight = FontWeight.Bold,
                    color = BrandOrange,
                    letterSpacing = 0.8.sp
                )

                Spacer(modifier = Modifier.height(4.dp))

                // Certificate Name
                Text(
                    text = item.certificateName ?: "Course Completion Certificate",
                    fontSize = 15.sp,
                    fontWeight = FontWeight.Bold,
                    color = NavyDark
                )

                Spacer(modifier = Modifier.height(2.dp))

                // Course & Issued Date
                Text(
                    text = "${item.courseTitle ?: "Course"} • Issued ${item.issuedAt ?: "recently"}",
                    fontSize = 12.sp,
                    color = LightMuted
                )

                Spacer(modifier = Modifier.height(16.dp))

                // ONLY 2 BUTTONS: Full Screen View & Download
                Row(
                    modifier = Modifier.fillMaxWidth(),
                    horizontalArrangement = Arrangement.spacedBy(10.dp)
                ) {
                    // Button 1: Full Screen View
                    OutlinedButton(
                        onClick = onFullScreenClick,
                        modifier = Modifier.weight(1f),
                        shape = RoundedCornerShape(8.dp),
                        border = BorderStroke(1.dp, Color(0xFFE2E8F0))
                    ) {
                        Icon(Icons.Default.Fullscreen, contentDescription = "Full Screen", modifier = Modifier.size(16.dp))
                        Spacer(modifier = Modifier.width(6.dp))
                        Text("Full Screen View", fontSize = 12.sp, fontWeight = FontWeight.Bold)
                    }

                    // Button 2: Download
                    Button(
                        onClick = onDownloadClick,
                        modifier = Modifier.weight(1f),
                        colors = ButtonDefaults.buttonColors(containerColor = NavyDark),
                        shape = RoundedCornerShape(8.dp)
                    ) {
                        Icon(Icons.Default.Download, contentDescription = "Download", tint = Color.White, modifier = Modifier.size(16.dp))
                        Spacer(modifier = Modifier.width(6.dp))
                        Text("Download", fontSize = 12.sp, fontWeight = FontWeight.Bold, color = Color.White)
                    }
                }
            }
        }
    }
}

/**
 * In-App High Performance Certificate Image View with loading, pinch-to-zoom, and error fallback
 */
@SuppressLint("SetJavaScriptEnabled")
@Composable
fun CertificateImageView(
    imageUrl: String,
    modifier: Modifier = Modifier,
    fallbackContent: (@Composable (onRetry: () -> Unit) -> Unit)? = null
) {
    var isLoading by remember(imageUrl) { mutableStateOf(true) }
    var hasError by remember(imageUrl) { mutableStateOf(false) }
    var reloadKey by remember(imageUrl) { mutableStateOf(0) }

    val baseUrl = remember(imageUrl) {
        try {
            val uri = Uri.parse(imageUrl)
            if (uri.scheme != null && uri.host != null) "${uri.scheme}://${uri.host}/" else null
        } catch (_: Exception) {
            null
        }
    }

    val html = remember(imageUrl) {
        """
        <html>
          <head>
            <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=5.0, user-scalable=yes"/>
            <style>
              * { box-sizing: border-box; }
              html, body {
                margin: 0;
                padding: 0;
                width: 100%;
                height: 100%;
                background: #0F172A;
                display: flex;
                justify-content: center;
                align-items: center;
                overflow: hidden;
              }
              img {
                max-width: 100%;
                max-height: 100%;
                object-fit: contain;
                display: block;
              }
            </style>
          </head>
          <body>
            <img src="$imageUrl"
                 onload="AndroidBridge && AndroidBridge.onLoaded();"
                 onerror="AndroidBridge && AndroidBridge.onError();" />
          </body>
        </html>
        """.trimIndent()
    }

    Box(modifier = modifier, contentAlignment = Alignment.Center) {
        if (hasError && fallbackContent != null) {
            fallbackContent {
                hasError = false
                isLoading = true
                reloadKey++
            }
        } else {
            AndroidView(
                modifier = Modifier.fillMaxSize(),
                factory = { context ->
                    WebView(context).apply {
                        setBackgroundColor(android.graphics.Color.parseColor("#0F172A"))
                        settings.javaScriptEnabled = true
                        settings.domStorageEnabled = true
                        settings.allowFileAccess = true
                        settings.useWideViewPort = true
                        settings.loadWithOverviewMode = true
                        settings.builtInZoomControls = true
                        settings.displayZoomControls = false
                        addJavascriptInterface(
                            object {
                                @android.webkit.JavascriptInterface
                                fun onLoaded() {
                                    post {
                                        isLoading = false
                                        hasError = false
                                    }
                                }

                                @android.webkit.JavascriptInterface
                                fun onError() {
                                    post {
                                        isLoading = false
                                        hasError = true
                                    }
                                }
                            },
                            "AndroidBridge"
                        )
                        webViewClient = object : WebViewClient() {
                            override fun onPageFinished(view: WebView?, url: String?) {
                                // Image onload/onerror handles final state, but guard against hanging spinner
                                postDelayed({
                                    if (isLoading && !hasError) {
                                        isLoading = false
                                    }
                                }, 800)
                            }

                            override fun onReceivedError(
                                view: WebView?,
                                request: WebResourceRequest?,
                                error: WebResourceError?
                            ) {
                                if (request?.isForMainFrame == true) {
                                    isLoading = false
                                    hasError = true
                                }
                            }
                        }
                        webChromeClient = WebChromeClient()
                        tag = Pair(imageUrl, reloadKey)
                        loadDataWithBaseURL(baseUrl, html, "text/html", "UTF-8", null)
                    }
                },
                update = { webView ->
                    val currentTag = Pair(imageUrl, reloadKey)
                    if (webView.tag != currentTag) {
                        webView.tag = currentTag
                        webView.loadDataWithBaseURL(baseUrl, html, "text/html", "UTF-8", null)
                    }
                }
            )
        }

        if (isLoading && !hasError) {
            CircularProgressIndicator(
                color = BrandOrange,
                modifier = Modifier.size(36.dp),
                strokeWidth = 3.dp
            )
        }
    }
}

/**
 * In-App Download Manager helper
 */
fun downloadCertificate(context: Context, item: CertificateItem) {
    val imgUrl = item.imageUrl
    if (imgUrl.isNullOrBlank()) {
        Toast.makeText(context, "Certificate image URL unavailable", Toast.LENGTH_SHORT).show()
        return
    }

    try {
        val fileName = "${item.certificateId ?: "Certificate"}.png"
        val request = DownloadManager.Request(Uri.parse(imgUrl)).apply {
            setTitle(item.certificateName ?: "Downloading Certificate")
            setDescription("Downloading verified certificate ${item.certificateId ?: ""}")
            setNotificationVisibility(DownloadManager.Request.VISIBILITY_VISIBLE_NOTIFY_COMPLETED)
            setDestinationInExternalPublicDir(Environment.DIRECTORY_DOWNLOADS, fileName)
            setAllowedOverMetered(true)
            setAllowedOverRoaming(true)
        }

        val manager = context.getSystemService(Context.DOWNLOAD_SERVICE) as? DownloadManager
        manager?.enqueue(request)
        Toast.makeText(context, "Downloading ${item.certificateId ?: "certificate"}...", Toast.LENGTH_SHORT).show()
    } catch (_: Exception) {
        val intent = Intent(Intent.ACTION_VIEW, Uri.parse(imgUrl))
        context.startActivity(intent)
    }
}

/**
 * Native Share Certificate helper
 */
fun shareCertificate(context: Context, item: CertificateItem) {
    try {
        val shareIntent = Intent(Intent.ACTION_SEND).apply {
            type = "text/plain"
            putExtra(Intent.EXTRA_SUBJECT, item.certificateName ?: "Certificate")
            putExtra(
                Intent.EXTRA_TEXT,
                "View my verified certificate '${item.certificateName}' (Ref ID: ${item.certificateId}) from IoNoxe Tech Solutions: ${item.imageUrl ?: "https://ionox.in"}"
            )
        }
        context.startActivity(Intent.createChooser(shareIntent, "Share Certificate"))
    } catch (_: Exception) {}
}

@Preview(showBackground = true)
@Composable
fun CertificatesScreenPreview() {
    IONOXELMSTheme {
        CertificatesScreen()
    }
}
