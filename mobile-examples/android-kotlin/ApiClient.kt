package com.example.app.api

import java.net.URL
import java.security.MessageDigest
import javax.crypto.Mac
import javax.crypto.spec.SecretKeySpec

/**
 * Example Kotlin API client that signs requests with HMAC-SHA256.
 * Mirrors the server-side RequestSigner algorithm.
 */
object ApiSigner {

    private const val SECRET = "PUT_A_REAL_SECRET_HERE" // store in BuildConfig / Keystore in production

    /**
     * Build HMAC-SHA256 signature for an API request.
     *
     * @param method     HTTP method (GET, POST, etc.)
     * @param path       URL path without host (e.g. /api/v1/profile)
     * @param params     Request parameters (query + body merged)
     * @param timestamp  Unix timestamp (seconds)
     * @param nonce      Unique random string
     */
    fun sign(
        method: String,
        path: String,
        params: Map<String, String>,
        timestamp: Long,
        nonce: String
    ): String {
        val sortedParams = params.toSortedMap()
            .entries.joinToString("&") { "${it.key}=${it.value}" }

        val payload = listOf(
            method.uppercase(),
            path,
            sortedParams,
            timestamp.toString(),
            nonce
        ).joinToString("\n")

        val mac = Mac.getInstance("HmacSHA256")
        mac.init(SecretKeySpec(SECRET.toByteArray(), "HmacSHA256"))
        return mac.doFinal(payload.toByteArray()).joinToString("") { "%02x".format(it) }
    }

    fun generateNonce(): String {
        val bytes = ByteArray(16)
        java.security.SecureRandom().nextBytes(bytes)
        return bytes.joinToString("") { "%02x".format(it) }
    }
}

// Usage example with OkHttp:
//
// val timestamp = System.currentTimeMillis() / 1000
// val nonce = ApiSigner.generateNonce()
// val signature = ApiSigner.sign("GET", "/api/v1/profile", emptyMap(), timestamp, nonce)
//
// val request = Request.Builder()
//     .url("https://example.com/api/v1/profile")
//     .addHeader("Authorization", "Bearer $accessToken")
//     .addHeader("X-Api-Timestamp", timestamp.toString())
//     .addHeader("X-Api-Nonce", nonce)
//     .addHeader("X-Api-Signature", signature)
//     .build()
