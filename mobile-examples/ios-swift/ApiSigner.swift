import Foundation
import CryptoKit

/// Example Swift API client that signs requests with HMAC-SHA256.
/// Mirrors the server-side RequestSigner algorithm.
enum ApiSigner {

    // In production, store this in Keychain, not in source code
    private static let secret = "PUT_A_REAL_SECRET_HERE"

    /// Build HMAC-SHA256 signature for an API request.
    ///
    /// - Parameters:
    ///   - method:    HTTP method (GET, POST, etc.)
    ///   - path:      URL path without host (e.g. /api/v1/profile)
    ///   - params:    Request parameters (query + body merged)
    ///   - timestamp: Unix timestamp (seconds)
    ///   - nonce:     Unique random string
    /// - Returns: Hex-encoded HMAC-SHA256 signature
    static func sign(
        method: String,
        path: String,
        params: [String: String] = [:],
        timestamp: Int,
        nonce: String
    ) -> String {
        let sortedParams = params.sorted(by: { $0.key < $1.key })
            .map { "\($0.key)=\($0.value)" }
            .joined(separator: "&")

        let payload = [
            method.uppercased(),
            path,
            sortedParams,
            String(timestamp),
            nonce
        ].joined(separator: "\n")

        let key = SymmetricKey(data: Data(secret.utf8))
        let signature = HMAC<SHA256>.authenticationCode(
            for: Data(payload.utf8),
            using: key
        )
        return signature.map { String(format: "%02x", $0) }.joined()
    }

    static func generateNonce() -> String {
        var bytes = [UInt8](repeating: 0, count: 16)
        _ = SecRandomCopyBytes(kSecRandomDefault, bytes.count, &bytes)
        return bytes.map { String(format: "%02x", $0) }.joined()
    }
}

// Usage example with URLSession:
//
// let timestamp = Int(Date().timeIntervalSince1970)
// let nonce = ApiSigner.generateNonce()
// let signature = ApiSigner.sign(
//     method: "GET", path: "/api/v1/profile",
//     timestamp: timestamp, nonce: nonce
// )
//
// var request = URLRequest(url: URL(string: "https://example.com/api/v1/profile")!)
// request.setValue("Bearer \(accessToken)", forHTTPHeaderField: "Authorization")
// request.setValue(String(timestamp), forHTTPHeaderField: "X-Api-Timestamp")
// request.setValue(nonce, forHTTPHeaderField: "X-Api-Nonce")
// request.setValue(signature, forHTTPHeaderField: "X-Api-Signature")
