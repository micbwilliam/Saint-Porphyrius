<?php
/**
 * Saint Porphyrius - Native Web Push transport
 *
 * Sends push messages straight to the browser vendors' push services
 * (FCM, Mozilla autopush, WNS, Apple) with no third-party provider:
 *   - VAPID (RFC 8292): an ES256 JWT signed with our own P-256 key
 *   - Message encryption (RFC 8291) with the aes128gcm encoding (RFC 8188)
 *
 * Pure PHP on top of ext-openssl. No composer, no gmp.
 */

if (!defined('ABSPATH')) {
    exit;
}

class SP_WebPush {

    const KEYS_OPTION = 'sp_vapid_keys';
    const RECORD_SIZE = 4096;
    /** Leave room for the 16-byte tag, the padding delimiter and the 86-byte header. */
    const MAX_PAYLOAD = 3000;
    const JWT_LIFETIME = 43200; // 12h (the spec allows at most 24h)

    /** DER prefix of a SubjectPublicKeyInfo for an uncompressed P-256 point. */
    const P256_SPKI_PREFIX = '3059301306072a8648ce3d020106082a8648ce3d030107034200';

    private static $jwt_cache = array();
    private static $keys = null;

    /* ------------------------------------------------------------------
     * Capability + keys
     * ---------------------------------------------------------------- */

    /**
     * Can this server do native Web Push at all?
     */
    public static function is_supported() {
        return function_exists('openssl_pkey_new')
            && function_exists('openssl_pkey_derive')
            && function_exists('openssl_sign')
            && function_exists('hash_hkdf')
            && function_exists('openssl_encrypt')
            && in_array('aes-128-gcm', openssl_get_cipher_methods(), true);
    }

    /**
     * The VAPID key pair. Created once and never regenerated: every browser
     * subscription is bound to this public key, so replacing it would silently
     * kill every existing subscription.
     *
     * @param bool $create Generate the pair if it does not exist yet.
     * @return array|null array('public' => b64url 65-byte point, 'private_pem' => PEM)
     */
    public static function get_keys($create = true) {
        if (self::$keys !== null) {
            return self::$keys;
        }

        $keys = get_option(self::KEYS_OPTION);
        if (self::is_key_pair($keys)) {
            self::$keys = $keys;
            return $keys;
        }

        // The option cache can be stale (a persistent object cache does not see a
        // write made from WP-CLI), and add_option() would then happily overwrite
        // the stored pair. So the database is asked directly, and the row is
        // created with INSERT IGNORE: whoever gets there first wins, for good.
        $keys = self::read_keys_from_db();
        if (!$keys && $create && self::is_supported()) {
            $pair = self::generate_key_pair();
            if (!$pair) {
                return null;
            }

            global $wpdb;
            $wpdb->query($wpdb->prepare(
                "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')",
                self::KEYS_OPTION,
                maybe_serialize(array(
                    'public'      => self::b64url_encode($pair['public']),
                    'private_pem' => $pair['private_pem'],
                    'created_at'  => time(),
                ))
            ));

            $keys = self::read_keys_from_db();
        }

        if (!$keys) {
            return null;
        }

        // Make the option API agree with the database from here on.
        wp_cache_delete(self::KEYS_OPTION, 'options');
        $notoptions = wp_cache_get('notoptions', 'options');
        if (is_array($notoptions) && isset($notoptions[self::KEYS_OPTION])) {
            unset($notoptions[self::KEYS_OPTION]);
            wp_cache_set('notoptions', $notoptions, 'options');
        }

        self::$keys = $keys;
        return $keys;
    }

    private static function is_key_pair($keys) {
        return is_array($keys) && !empty($keys['public']) && !empty($keys['private_pem']);
    }

    private static function read_keys_from_db() {
        global $wpdb;
        $raw = $wpdb->get_var($wpdb->prepare(
            "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s LIMIT 1",
            self::KEYS_OPTION
        ));
        $keys = $raw ? maybe_unserialize($raw) : null;
        return self::is_key_pair($keys) ? $keys : null;
    }

    /**
     * Public key for PushManager.subscribe({applicationServerKey}).
     */
    public static function get_public_key() {
        $keys = self::get_keys(true);
        return $keys ? $keys['public'] : '';
    }

    /**
     * Generate a P-256 key pair.
     *
     * @return array|null array('public' => raw 65 bytes, 'private_pem' => PEM)
     */
    public static function generate_key_pair() {
        $res = openssl_pkey_new(array(
            'curve_name'       => 'prime256v1',
            'private_key_type' => OPENSSL_KEYTYPE_EC,
        ));
        if (!$res) {
            return null;
        }

        $pem = '';
        if (!openssl_pkey_export($res, $pem)) {
            return null;
        }

        $details = openssl_pkey_get_details($res);
        if (empty($details['ec']['x']) || empty($details['ec']['y'])) {
            return null;
        }

        $public = "\x04"
            . str_pad($details['ec']['x'], 32, "\x00", STR_PAD_LEFT)
            . str_pad($details['ec']['y'], 32, "\x00", STR_PAD_LEFT);

        return array('public' => $public, 'private_pem' => $pem);
    }

    /* ------------------------------------------------------------------
     * Subscription validation
     * ---------------------------------------------------------------- */

    /**
     * Push-service hosts we are willing to POST to. The endpoint comes from the
     * browser, i.e. from the user, so without this list the subscribe endpoint
     * would be a way to make the server send requests to arbitrary URLs.
     */
    public static function allowed_hosts() {
        return apply_filters('sp_webpush_allowed_hosts', array(
            'fcm.googleapis.com',
            'android.googleapis.com',
            '.push.services.mozilla.com',
            '.notify.windows.com',
            '.push.apple.com',
        ));
    }

    /**
     * @return true|WP_Error
     */
    public static function validate_subscription($endpoint, $p256dh, $auth) {
        $endpoint = (string) $endpoint;
        if ($endpoint === '' || strlen($endpoint) > 2000) {
            return new WP_Error('bad_endpoint', 'Invalid push endpoint');
        }

        $parts = wp_parse_url($endpoint);
        if (empty($parts['scheme']) || strtolower($parts['scheme']) !== 'https' || empty($parts['host'])) {
            return new WP_Error('bad_endpoint', 'Push endpoint must be https');
        }
        if (!empty($parts['user']) || !empty($parts['pass'])) {
            return new WP_Error('bad_endpoint', 'Invalid push endpoint');
        }
        if (!empty($parts['port']) && (int) $parts['port'] !== 443) {
            return new WP_Error('bad_endpoint', 'Invalid push endpoint port');
        }

        $host = strtolower($parts['host']);
        $ok = false;
        foreach (self::allowed_hosts() as $allowed) {
            $allowed = strtolower($allowed);
            if ($allowed === '') {
                continue;
            }
            if ($allowed[0] === '.') {
                if (substr($host, -strlen($allowed)) === $allowed) {
                    $ok = true;
                    break;
                }
            } elseif ($host === $allowed) {
                $ok = true;
                break;
            }
        }
        if (!$ok) {
            return new WP_Error('bad_endpoint', 'Unknown push service');
        }

        $pub = self::b64url_decode($p256dh);
        if ($pub === false || strlen($pub) !== 65 || $pub[0] !== "\x04") {
            return new WP_Error('bad_key', 'Invalid p256dh key');
        }
        $secret = self::b64url_decode($auth);
        if ($secret === false || strlen($secret) !== 16) {
            return new WP_Error('bad_key', 'Invalid auth secret');
        }

        return true;
    }

    /* ------------------------------------------------------------------
     * VAPID
     * ---------------------------------------------------------------- */

    /**
     * Authorization header value for one push-service origin.
     *
     * @return string|WP_Error
     */
    public static function vapid_authorization($endpoint) {
        $keys = self::get_keys(true);
        if (!$keys) {
            return new WP_Error('no_keys', 'VAPID keys are not available');
        }

        $parts = wp_parse_url($endpoint);
        $audience = $parts['scheme'] . '://' . $parts['host'];

        $now = time();
        if (isset(self::$jwt_cache[$audience]) && self::$jwt_cache[$audience]['exp'] > $now + 300) {
            $jwt = self::$jwt_cache[$audience]['jwt'];
        } else {
            $exp = $now + self::JWT_LIFETIME;
            $jwt = self::sign_jwt(array(
                'aud' => $audience,
                'exp' => $exp,
                'sub' => self::vapid_subject(),
            ), $keys['private_pem']);
            if (is_wp_error($jwt)) {
                return $jwt;
            }
            self::$jwt_cache[$audience] = array('jwt' => $jwt, 'exp' => $exp);
        }

        return 'vapid t=' . $jwt . ', k=' . $keys['public'];
    }

    /**
     * The contact claim. Apple's push service refuses the whole token
     * ("BadJwtToken") when this is not a believable public address -- an admin
     * email on a .local or example domain is enough to break every iPhone -- so
     * the site's own https URL is preferred and the email is only a fallback.
     */
    private static function vapid_subject() {
        $home = home_url('/');
        $host = strtolower((string) wp_parse_url($home, PHP_URL_HOST));
        $email = sanitize_email(get_option('admin_email'));
        $email_host = $email ? strtolower(substr(strrchr($email, '@'), 1)) : '';

        if (strpos($home, 'https://') === 0 && self::is_public_host($host)) {
            $subject = $home;
        } elseif ($email && self::is_public_host($email_host)) {
            $subject = 'mailto:' . $email;
        } else {
            $subject = $email ? 'mailto:' . $email : $home;
        }

        return apply_filters('sp_webpush_vapid_subject', $subject);
    }

    private static function is_public_host($host) {
        if ($host === '' || strpos($host, '.') === false || filter_var($host, FILTER_VALIDATE_IP)) {
            return false;
        }
        return !preg_match('/(^|\.)(localhost|local|test|example|invalid|internal|lan)$|(^|\.)example\.(com|org|net)$/', $host);
    }

    /**
     * ES256 JWT. OpenSSL returns the signature DER-encoded; JWS wants raw r||s.
     *
     * @return string|WP_Error
     */
    public static function sign_jwt(array $claims, $private_pem) {
        $header = self::b64url_encode(wp_json_encode(array('typ' => 'JWT', 'alg' => 'ES256')));
        $body   = self::b64url_encode(wp_json_encode($claims));
        $input  = $header . '.' . $body;

        $der = '';
        if (!openssl_sign($input, $der, $private_pem, OPENSSL_ALGO_SHA256)) {
            return new WP_Error('sign_failed', 'Could not sign the VAPID token');
        }

        $raw = self::der_signature_to_raw($der);
        if ($raw === false) {
            return new WP_Error('sign_failed', 'Unexpected signature format');
        }

        return $input . '.' . self::b64url_encode($raw);
    }

    /**
     * SEQUENCE { INTEGER r, INTEGER s } -> 32-byte r || 32-byte s
     *
     * @return string|false
     */
    public static function der_signature_to_raw($der) {
        $len = strlen($der);
        if ($len < 8 || $der[0] !== "\x30") {
            return false;
        }
        $pos = 1;
        $seq_len = ord($der[$pos++]);
        if ($seq_len & 0x80) {
            $pos += ($seq_len & 0x7f);
        }

        $out = '';
        for ($i = 0; $i < 2; $i++) {
            if ($pos + 2 > $len || $der[$pos] !== "\x02") {
                return false;
            }
            $int_len = ord($der[$pos + 1]);
            $pos += 2;
            if ($int_len > 33 || $pos + $int_len > $len) {
                return false;
            }
            $int = ltrim(substr($der, $pos, $int_len), "\x00");
            $pos += $int_len;
            if (strlen($int) > 32) {
                return false;
            }
            $out .= str_pad($int, 32, "\x00", STR_PAD_LEFT);
        }

        return $out;
    }

    /* ------------------------------------------------------------------
     * RFC 8291 encryption
     * ---------------------------------------------------------------- */

    /**
     * Encrypt a payload for one subscription (aes128gcm).
     *
     * $local and $salt exist only so the implementation can be checked against
     * the RFC 8291 test vector; production callers leave them null.
     *
     * @param string     $payload  Plain text to deliver.
     * @param string     $p256dh   b64url client public key.
     * @param string     $auth     b64url client auth secret.
     * @param array|null $local    array('public' => raw 65 bytes, 'private_pem' => PEM)
     * @param string|null $salt    16 raw bytes
     * @return string|WP_Error Binary request body.
     */
    public static function encrypt($payload, $p256dh, $auth, $local = null, $salt = null) {
        $ua_public   = self::b64url_decode($p256dh);
        $auth_secret = self::b64url_decode($auth);
        if ($ua_public === false || strlen($ua_public) !== 65 || $auth_secret === false || strlen($auth_secret) !== 16) {
            return new WP_Error('bad_key', 'Invalid subscription keys');
        }

        if ($local === null) {
            $local = self::generate_key_pair();
            if (!$local) {
                return new WP_Error('keygen_failed', 'Could not create an ephemeral key');
            }
        }
        if ($salt === null) {
            $salt = random_bytes(16);
        }

        $ua_pem = "-----BEGIN PUBLIC KEY-----\n"
            . chunk_split(base64_encode(hex2bin(self::P256_SPKI_PREFIX) . $ua_public), 64, "\n")
            . "-----END PUBLIC KEY-----\n";

        $ua_key = openssl_pkey_get_public($ua_pem);
        $as_key = openssl_pkey_get_private($local['private_pem']);
        if (!$ua_key || !$as_key) {
            return new WP_Error('bad_key', 'Subscription key is not a valid P-256 point');
        }

        $shared = openssl_pkey_derive($ua_key, $as_key);
        if ($shared === false || strlen($shared) !== 32) {
            return new WP_Error('ecdh_failed', 'Key agreement failed');
        }

        $key_info = "WebPush: info\x00" . $ua_public . $local['public'];
        $ikm   = hash_hkdf('sha256', $shared, 32, $key_info, $auth_secret);
        $cek   = hash_hkdf('sha256', $ikm, 16, "Content-Encoding: aes128gcm\x00", $salt);
        $nonce = hash_hkdf('sha256', $ikm, 12, "Content-Encoding: nonce\x00", $salt);

        // A single, last record: payload followed by the 0x02 delimiter.
        $tag = '';
        $cipher = openssl_encrypt($payload . "\x02", 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, $tag, '', 16);
        if ($cipher === false) {
            return new WP_Error('encrypt_failed', 'Encryption failed');
        }

        return $salt
            . pack('N', self::RECORD_SIZE)
            . chr(strlen($local['public']))
            . $local['public']
            . $cipher
            . $tag;
    }

    /* ------------------------------------------------------------------
     * Sending
     * ---------------------------------------------------------------- */

    /**
     * Build the JSON the service worker expects, trimmed to fit one record.
     */
    public static function build_payload($title, $message, $url = '', $extra = array()) {
        $data = array_merge(array(
            'title' => (string) $title,
            'body'  => (string) $message,
            'url'   => (string) $url,
        ), is_array($extra) ? $extra : array());

        $flags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;
        $json = wp_json_encode($data, $flags);

        // Too long for one record: shorten the body (on a character boundary) until it fits.
        $budget = strlen($data['body']);
        $guard = 0;
        while (strlen($json) > self::MAX_PAYLOAD && $budget > 0 && $guard++ < 40) {
            $budget = max(0, $budget - max(16, strlen($json) - self::MAX_PAYLOAD + 4));
            $data['body'] = self::cut_utf8($data['body'], $budget) . '…';
            $json = wp_json_encode($data, $flags);
        }
        if (strlen($json) > self::MAX_PAYLOAD) {
            // Title/url alone are oversized: send a minimal, always-valid message.
            $json = wp_json_encode(array(
                'title' => self::cut_utf8((string) $title, 200),
                'body'  => '',
                'url'   => strlen((string) $url) <= 1000 ? (string) $url : '',
            ), $flags);
        }

        return $json;
    }

    /**
     * Cut a UTF-8 string to at most $bytes bytes without splitting a character.
     */
    private static function cut_utf8($text, $bytes) {
        if (strlen($text) <= $bytes) {
            return $text;
        }
        if (function_exists('mb_strcut')) {
            return mb_strcut($text, 0, $bytes, 'UTF-8');
        }
        $text = substr($text, 0, $bytes);
        // Drop a trailing partial sequence.
        return (string) preg_replace('/[\xC0-\xFF][\x80-\xBF]*$/', '', $text);
    }

    /**
     * Send one payload to many subscriptions in parallel.
     *
     * @param array  $subscriptions Rows/arrays with id, endpoint, p256dh, auth.
     * @param string $payload       JSON from build_payload().
     * @param array  $options       ttl (seconds), urgency (very-low|low|normal|high), topic.
     * @return array id => array('status' => int, 'error' => string)
     */
    public static function send_many($subscriptions, $payload, $options = array()) {
        $results = array();
        if (empty($subscriptions)) {
            return $results;
        }

        $ttl     = isset($options['ttl']) ? max(0, (int) $options['ttl']) : 86400;
        $urgency = isset($options['urgency']) ? $options['urgency'] : 'normal';
        $timeout = isset($options['timeout']) ? max(3, (int) $options['timeout']) : 15;

        $requests = array();
        foreach ($subscriptions as $sub) {
            $sub = (array) $sub;
            $id = isset($sub['id']) ? $sub['id'] : md5($sub['endpoint']);

            $valid = self::validate_subscription($sub['endpoint'], $sub['p256dh'], $sub['auth']);
            if (is_wp_error($valid)) {
                // A row we would never have stored today: treat as permanently gone.
                $results[$id] = array('status' => 410, 'error' => $valid->get_error_message());
                continue;
            }

            $body = self::encrypt($payload, $sub['p256dh'], $sub['auth']);
            if (is_wp_error($body)) {
                // Only a bad subscription key means the device is gone; anything else is
                // a problem on this server and must not switch the subscription off.
                $results[$id] = array(
                    'status' => $body->get_error_code() === 'bad_key' ? 410 : 0,
                    'error'  => $body->get_error_message(),
                );
                continue;
            }

            $authz = self::vapid_authorization($sub['endpoint']);
            if (is_wp_error($authz)) {
                $results[$id] = array('status' => 0, 'error' => $authz->get_error_message());
                continue;
            }

            $headers = array(
                'Authorization'    => $authz,
                'Content-Type'     => 'application/octet-stream',
                'Content-Encoding' => 'aes128gcm',
                'TTL'              => (string) $ttl,
                'Urgency'          => $urgency,
            );
            if (!empty($options['topic'])) {
                $headers['Topic'] = substr(preg_replace('/[^A-Za-z0-9_-]/', '', $options['topic']), 0, 32);
            }

            $requests[$id] = array('url' => $sub['endpoint'], 'headers' => $headers, 'body' => $body);
        }

        if (empty($requests)) {
            return $results;
        }

        $sent = function_exists('curl_multi_init')
            ? self::dispatch_curl_multi($requests, $timeout)
            : self::dispatch_sequential($requests, $timeout);

        return $results + $sent;
    }

    private static function dispatch_curl_multi($requests, $timeout) {
        $results = array();
        $mh = curl_multi_init();
        if (defined('CURLMOPT_MAX_TOTAL_CONNECTIONS')) {
            curl_multi_setopt($mh, CURLMOPT_MAX_TOTAL_CONNECTIONS, 20);
        }
        if (defined('CURLMOPT_PIPELINING') && defined('CURLPIPE_MULTIPLEX')) {
            curl_multi_setopt($mh, CURLMOPT_PIPELINING, CURLPIPE_MULTIPLEX);
        }

        $handles = array();
        foreach ($requests as $id => $req) {
            $header_lines = array();
            foreach ($req['headers'] as $name => $value) {
                $header_lines[] = $name . ': ' . $value;
            }
            $header_lines[] = 'Expect:';

            $ch = curl_init();
            curl_setopt($ch, CURLOPT_URL, $req['url']);
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $req['body']);
            curl_setopt($ch, CURLOPT_HTTPHEADER, $header_lines);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
            curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 8);
            curl_setopt($ch, CURLOPT_TIMEOUT, $timeout);
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
            curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
            if (defined('CURLOPT_PROTOCOLS') && defined('CURLPROTO_HTTPS')) {
                curl_setopt($ch, CURLOPT_PROTOCOLS, CURLPROTO_HTTPS);
            }
            if (defined('CURL_HTTP_VERSION_2TLS')) {
                curl_setopt($ch, CURLOPT_HTTP_VERSION, CURL_HTTP_VERSION_2TLS);
            }
            curl_multi_add_handle($mh, $ch);
            $handles[$id] = $ch;
        }

        $running = null;
        do {
            $status = curl_multi_exec($mh, $running);
            if ($running) {
                curl_multi_select($mh, 1.0);
            }
        } while ($running && $status === CURLM_OK);

        // Without draining the message queue, curl_error() stays empty for
        // connection-level failures (DNS, TLS, refused, timeout).
        while (curl_multi_info_read($mh)) {
            // nothing to do: reading is what fills in each handle's error
        }

        foreach ($handles as $id => $ch) {
            $code  = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $error = curl_error($ch);
            $body  = (string) curl_multi_getcontent($ch);
            $results[$id] = array(
                'status' => $code,
                'error'  => $code >= 200 && $code < 300 ? '' : ($error !== '' ? $error : substr(trim(wp_strip_all_tags($body)), 0, 200)),
            );
            curl_multi_remove_handle($mh, $ch);
            if (PHP_VERSION_ID < 80000) {
                curl_close($ch); // a no-op since 8.0, deprecated in 8.5
            }
        }
        curl_multi_close($mh);

        return $results;
    }

    private static function dispatch_sequential($requests, $timeout) {
        $results = array();
        foreach ($requests as $id => $req) {
            $response = wp_remote_post($req['url'], array(
                'headers'     => $req['headers'],
                'body'        => $req['body'],
                'timeout'     => $timeout,
                'redirection' => 0,
            ));
            if (is_wp_error($response)) {
                $results[$id] = array('status' => 0, 'error' => $response->get_error_message());
                continue;
            }
            $code = (int) wp_remote_retrieve_response_code($response);
            $results[$id] = array(
                'status' => $code,
                'error'  => $code >= 200 && $code < 300 ? '' : substr(trim(wp_strip_all_tags(wp_remote_retrieve_body($response))), 0, 200),
            );
        }
        return $results;
    }

    /** The push service accepted the message. */
    public static function is_success($status) {
        return $status >= 200 && $status < 300;
    }

    /** The subscription no longer exists and must be dropped. */
    public static function is_gone($status) {
        return $status === 404 || $status === 410;
    }

    /* ------------------------------------------------------------------
     * Encoding helpers
     * ---------------------------------------------------------------- */

    public static function b64url_encode($bin) {
        return rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');
    }

    /**
     * @return string|false
     */
    public static function b64url_decode($text) {
        $text = trim((string) $text);
        if ($text === '' || !preg_match('/^[A-Za-z0-9_\-+\/]+=*$/', $text)) {
            return false;
        }
        $text = strtr(rtrim($text, '='), '-_', '+/');
        $pad = strlen($text) % 4;
        if ($pad) {
            $text .= str_repeat('=', 4 - $pad);
        }
        return base64_decode($text, true);
    }
}
