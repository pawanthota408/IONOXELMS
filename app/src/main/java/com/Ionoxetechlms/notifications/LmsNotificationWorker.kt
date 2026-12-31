package com.Ionoxetechlms.notifications

import android.app.NotificationChannel
import android.app.NotificationManager
import android.app.PendingIntent
import android.content.Context
import android.content.Intent
import android.os.Build
import androidx.core.app.NotificationCompat
import androidx.work.CoroutineWorker
import androidx.work.WorkerParameters
import com.Ionoxetechlms.MainActivity
import com.Ionoxetechlms.R
import com.Ionoxetechlms.data.api.ApiClient
import com.Ionoxetechlms.data.pref.UserPreferences

class LmsNotificationWorker(
    appContext: Context,
    workerParams: WorkerParameters
) : CoroutineWorker(appContext, workerParams) {

    override suspend fun doWork(): Result {
        val studentId = UserPreferences.getStudentId(applicationContext)
        if (studentId <= 0) return Result.success()

        return try {
            val response = ApiClient.apiService.getDashboard(studentId)
            val body = response.body() ?: return Result.success()
            val prefs = applicationContext.getSharedPreferences("lms_notif_prefs", Context.MODE_PRIVATE)

            val prevPending = prefs.getInt("last_pending", -1)
            val prevClass = prefs.getString("last_class", "") ?: ""

            val currentPending = body.assignmentsPending
            val currentClass = body.nextClass?.courseTitle?.trim().orEmpty()

            if ((prevPending == -1 && currentPending > 0) || (prevPending != -1 && currentPending > prevPending)) {
                showNotification(
                    id = 1001,
                    title = "New Assignment Assigned",
                    message = "You have $currentPending pending assignment(s) to complete."
                )
            }
            if (currentClass.isNotBlank() && currentClass != prevClass) {
                showNotification(
                    id = 1002,
                    title = "Upcoming Class Scheduled",
                    message = "Next class: $currentClass"
                )
            }

            prefs.edit()
                .putInt("last_pending", currentPending)
                .putString("last_class", currentClass)
                .apply()

            Result.success()
        } catch (_: Exception) {
            Result.retry()
        }
    }

    private fun showNotification(id: Int, title: String, message: String) {
        val manager = applicationContext.getSystemService(Context.NOTIFICATION_SERVICE) as NotificationManager
        val channelId = "ionoxe_lms_alerts"

        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.O) {
            val channel = NotificationChannel(
                channelId,
                "Assignments & Classes",
                NotificationManager.IMPORTANCE_HIGH
            )
            manager.createNotificationChannel(channel)
        }

        val intent = Intent(applicationContext, MainActivity::class.java).apply {
            flags = Intent.FLAG_ACTIVITY_NEW_TASK or Intent.FLAG_ACTIVITY_CLEAR_TOP
        }
        val pendingIntent = PendingIntent.getActivity(
            applicationContext,
            id,
            intent,
            PendingIntent.FLAG_UPDATE_CURRENT or PendingIntent.FLAG_IMMUTABLE
        )

        val notification = NotificationCompat.Builder(applicationContext, channelId)
            .setSmallIcon(R.drawable.in_logo)
            .setContentTitle(title)
            .setContentText(message)
            .setPriority(NotificationCompat.PRIORITY_HIGH)
            .setAutoCancel(true)
            .setContentIntent(pendingIntent)
            .build()

        manager.notify(id, notification)
    }
}
