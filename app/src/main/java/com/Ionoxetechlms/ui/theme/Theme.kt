package com.Ionoxetechlms.ui.theme

import android.os.Build
import androidx.compose.foundation.isSystemInDarkTheme
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.darkColorScheme
import androidx.compose.material3.dynamicDarkColorScheme
import androidx.compose.material3.dynamicLightColorScheme
import androidx.compose.material3.lightColorScheme
import androidx.compose.runtime.Composable
import androidx.compose.ui.platform.LocalContext

private val DarkColorScheme = darkColorScheme(
    primary = ProfessionalGreen,
    onPrimary = WhiteBase,
    primaryContainer = ProfessionalGreenDeep,
    onPrimaryContainer = LightGreenSoft,
    secondary = ProfessionalGreenDark,
    onSecondary = WhiteBase,
    tertiary = LightGreenSoft,
    background = Slate950,
    onBackground = Slate100,
    surface = Slate900,
    onSurface = Slate100,
    surfaceVariant = Slate800,
    onSurfaceVariant = Slate400,
    outline = Slate700,
    outlineVariant = Slate800,
    error = ErrorRed,
    onError = WhiteBase
)

private val LightColorScheme = lightColorScheme(
    primary = ProfessionalGreen,
    onPrimary = WhiteBase,
    primaryContainer = LightGreenSoft,
    onPrimaryContainer = ProfessionalGreenDeep,
    secondary = ProfessionalGreenDark,
    onSecondary = WhiteBase,
    tertiary = LightGreenWave,
    background = Slate50,
    onBackground = Slate900,
    surface = WhiteBase,
    onSurface = Slate900,
    surfaceVariant = Slate100,
    onSurfaceVariant = Slate600,
    outline = Slate200,
    outlineVariant = Slate100,
    error = ErrorRed,
    onError = WhiteBase
)

@Composable
fun IONOXELMSTheme(
    darkTheme: Boolean = isSystemInDarkTheme(),
    dynamicColor: Boolean = false,
    content: @Composable () -> Unit
) {
    val colorScheme = when {
        dynamicColor && Build.VERSION.SDK_INT >= Build.VERSION_CODES.S -> {
            val context = LocalContext.current
            if (darkTheme) dynamicDarkColorScheme(context) else dynamicLightColorScheme(context)
        }

        darkTheme -> DarkColorScheme
        else -> LightColorScheme
    }

    MaterialTheme(
        colorScheme = colorScheme,
        typography = AppTypography,
        content = content
    )
}
