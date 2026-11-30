<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

final class GS_ICT_Login_Security {
    const OPTION = 'gs_ict_login_security';
    private static $denied = false;
    private static $checked = false;

    public static function settings() {
        return wp_parse_args( get_option( self::OPTION, array() ), array(
            'enabled' => 0, 'limit' => 5, 'window' => 15, 'duration' => 60,
            'distributed' => 1, 'xmlrpc' => 0, 'generic' => 1,
            'turnstile' => 0, 'sitekey' => '', 'secret' => '',
            'block' => '', 'allow' => '',
        ) );
    }

    public static function init() {
        add_action( 'admin_menu', array( __CLASS__, 'menu' ), 15 );
        add_action( 'admin_post_gs_ict_login_settings', array( __CLASS__, 'save' ) );
        add_action( 'admin_post_gs_ict_block_ip', array( __CLASS__, 'block_ip' ) );
        add_action( 'admin_post_gs_ict_unblock_ip', array( __CLASS__, 'unblock_ip' ) );
        if ( defined( 'GS_ICT_DISABLE_LOGIN_SECURITY' ) && GS_ICT_DISABLE_LOGIN_SECURITY ) { return; }
        $s = self::settings();
        if ( $s['xmlrpc'] ) { add_filter( 'xmlrpc_enabled', '__return_false', PHP_INT_MAX ); }
        add_filter( 'authenticate', array( __CLASS__, 'guard' ), 45, 3 );
        add_action( 'login_init', array( __CLASS__, 'guard_login_endpoint' ), 1 );
        add_action( 'init', array( __CLASS__, 'guard_xmlrpc_endpoint' ), 1 );
        add_action( 'wp_login_failed', array( __CLASS__, 'failure' ), 20, 2 );
        add_action( 'login_enqueue_scripts', array( __CLASS__, 'assets' ) );
        add_action( 'login_form', array( __CLASS__, 'widget' ) );
        if ( $s['generic'] ) { add_filter( 'login_errors', array( __CLASS__, 'generic_error' ) ); }
    }

    public static function ip( $value = null ) {
        $value = null === $value ? ( $_SERVER['REMOTE_ADDR'] ?? '' ) : $value;
        if ( ! is_string( $value ) || ! filter_var( trim( $value ), FILTER_VALIDATE_IP ) ) { return ''; }
        return inet_ntop( inet_pton( trim( $value ) ) );
    }

    private static function ips( $text ) {
        return array_values( array_unique( array_filter( array_map( array( __CLASS__, 'ip' ), preg_split( '/\s+/', trim( (string) $text ) ) ) ) ) );
    }

    private static function key( $kind, $value ) {
        return 'gsict_ls_' . $kind . '_' . hash( 'sha256', $value );
    }

    private static function blocked( $ip, $s ) {
        return $ip && ! in_array( $ip, self::ips( $s['allow'] ), true ) &&
            ( in_array( $ip, self::ips( $s['block'] ), true ) ||
              ( $s['enabled'] && get_transient( self::key( 'block', $ip ) ) ) );
    }

    public static function guard_login_endpoint() {
        if ( self::blocked( self::ip(), self::settings() ) ) {
            wp_die( 'Inloggen tijdelijk niet mogelijk vanaf dit IP-adres.', 'Loginbeveiliging', array( 'response' => 429 ) );
        }
    }

    public static function guard_xmlrpc_endpoint() {
        if ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST && self::blocked( self::ip(), self::settings() ) ) {
            wp_die( 'Toegang tijdelijk niet mogelijk vanaf dit IP-adres.', 'Loginbeveiliging', array( 'response' => 429 ) );
        }
    }

    public static function source() {
        if ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) { return 'XML-RPC'; }
        if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) { return 'REST API'; }
        global $pagenow;
        return 'wp-login.php' === $pagenow ? 'wp-login.php' : 'Andere authenticatie';
    }

    private static function interactive() {
        global $pagenow;
        return 'wp-login.php' === $pagenow && ! ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST );
    }

    private static function count( $kind, $value, $minutes ) {
        $key = self::key( $kind, $value );
        $data = get_transient( $key );
        if ( ! is_array( $data ) || $data['until'] <= time() ) {
            $data = array( 'n' => 0, 'until' => time() + $minutes * 60 );
        }
        ++$data['n'];
        set_transient( $key, $data, max( 1, $data['until'] - time() ) );
        return $data['n'];
    }

    private static function deny( $message ) {
        self::$denied = true;
        return new WP_Error( 'gs_ict_login_denied', $message );
    }

    public static function guard( $user, $username, $password ) {
        if ( '' === (string) $username || '' === (string) $password || ( defined( 'WP_CLI' ) && WP_CLI ) ) { return $user; }
        $s = self::settings();
        $ip = self::ip();
        if ( self::blocked( $ip, $s ) ) { return self::deny( 'Inloggen tijdelijk niet mogelijk vanaf dit IP-adres.' ); }
        if ( $s['turnstile'] && ! self::interactive() && ! ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) && ! ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
            return self::deny( 'Log in via de standaard WordPress-inlogpagina om de botcontrole af te ronden.' );
        }
        if ( $s['turnstile'] && self::interactive() && ! self::$checked ) {
            $token = $_POST['cf-turnstile-response'] ?? '';
            if ( ! is_string( $token ) || strlen( $token ) > 2048 || '' === $token ) { return self::deny( 'Rond de botcontrole af en probeer opnieuw.' ); }
            $secret = GS_ICT_Crypto::decrypt( $s['secret'] );
            if ( ! $secret ) { return self::deny( 'Botcontrole niet beschikbaar. Neem contact op met de beheerder.' ); }
            $response = wp_remote_post( 'https://challenges.cloudflare.com/turnstile/v0/siteverify', array(
                'timeout' => 8, 'redirection' => 0,
                'body' => array( 'secret' => $secret, 'response' => wp_unslash( $token ) ),
            ) );
            $data = is_wp_error( $response ) ? null : json_decode( wp_remote_retrieve_body( $response ), true );
            $host = wp_parse_url( site_url(), PHP_URL_HOST );
            if ( empty( $data['success'] ) || ( $data['action'] ?? '' ) !== 'gs_ict_login' || strcasecmp( $data['hostname'] ?? '', $host ) !== 0 ) {
                return self::deny( 'Botcontrole mislukt. Probeer opnieuw.' );
            }
            self::$checked = true;
        }
        return $user;
    }

    public static function failure( $username, $error = null ) {
        if ( self::$denied ) { return; }
        $s = self::settings();
        $ip = self::ip();
        if ( ! $ip || in_array( $ip, self::ips( $s['allow'] ), true ) ) { return; }
        if ( $s['enabled'] && self::count( 'ip', $ip, $s['window'] ) >= $s['limit'] ) {
            if ( ! get_transient( self::key( 'block', $ip ) ) ) {
                set_transient( self::key( 'block', $ip ), 1, $s['duration'] * 60 );
                GS_ICT_Audit_Log::log( 'login_ip_blocked', 'IP tijdelijk geblokkeerd: ' . $ip, 'warning' );
            }
        }
        if ( $s['distributed'] ) {
            $account = strtolower( trim( (string) $username ) );
            if ( $account !== '' && self::count( 'account', $account, 60 ) === 5 ) {
                GS_ICT_Audit_Log::log( 'login_account_attack_detected', 'Minstens 5 mislukte logins voor dezelfde opgegeven gebruikersnaam binnen een uur.', 'warning' );
            }
            $n = self::count( 'site', 'all', 60 );
            if ( $n === 10 ) {
                GS_ICT_Audit_Log::log( 'login_attack_detected', 'Minstens 10 mislukte logins binnen een uur. Mogelijke gedistribueerde aanval.', 'warning' );
            }
        }
    }

    public static function generic_error( $error ) {
        // Preserve actionable bot/lockout and second-factor messages.
        if ( self::$denied || ( $_REQUEST['action'] ?? '' ) === 'gs_ict_2fa' ) { return $error; }
        if ( ( $_REQUEST['action'] ?? 'login' ) === 'login' && ! empty( $_POST['log'] ) ) { return 'Inloggen mislukt. Controleer je gegevens en probeer opnieuw.'; }
        return $error;
    }

    public static function assets() {
        if ( self::settings()['turnstile'] && ( $_REQUEST['action'] ?? 'login' ) === 'login' ) {
            wp_enqueue_script( 'gs-ict-turnstile', 'https://challenges.cloudflare.com/turnstile/v0/api.js', array(), null, true );
        }
    }

    public static function widget() {
        $s = self::settings();
        if ( $s['turnstile'] ) {
            echo '<div class="cf-turnstile" data-sitekey="' . esc_attr( $s['sitekey'] ) . '" data-action="gs_ict_login"></div>';
        }
    }

    public static function menu() {
        add_submenu_page( 'gs-ict', 'Loginbeveiliging', 'Loginbeveiliging', 'manage_options', 'gs-ict-login-security', array( __CLASS__, 'page' ) );
    }

    private static function auth( $nonce ) {
        if ( ! current_user_can( 'manage_options' ) ) { wp_die( 'Onvoldoende rechten.' ); }
        check_admin_referer( $nonce );
    }

    private static function redirect() {
        wp_safe_redirect( admin_url( 'admin.php?page=gs-ict-login-security' ) ); exit;
    }

    public static function save() {
        self::auth( 'gs_ict_login_settings' );
        $s = self::settings();
        foreach ( array( 'sitekey', 'secret', 'block', 'allow', 'limit', 'window', 'duration' ) as $field ) {
            if ( isset( $_POST[$field] ) && ! is_string( $_POST[$field] ) ) { wp_die( 'Ongeldige invoer.' ); }
        }
        foreach ( array( 'enabled', 'distributed', 'xmlrpc', 'generic', 'turnstile' ) as $key ) {
            $s[$key] = isset( $_POST[$key] ) ? 1 : 0;
        }
        foreach ( array( 'limit' => array( 3, 100 ), 'window' => array( 1, 120 ), 'duration' => array( 1, 1440 ) ) as $key => $range ) {
            $s[$key] = max( $range[0], min( $range[1], absint( $_POST[$key] ?? 0 ) ) );
        }
        foreach ( array( 'block', 'allow' ) as $key ) {
            $s[$key] = implode( "\n", self::ips( wp_unslash( $_POST[$key] ?? '' ) ) );
        }
        foreach ( array( 'block', 'allow' ) as $key ) {
            foreach ( preg_split( '/\s+/', trim( wp_unslash( $_POST[$key] ?? '' ) ) ) as $value ) {
                if ( $value !== '' && ! self::ip( $value ) ) { wp_die( 'Ongeldig IP-adres: ' . esc_html( $value ) ); }
            }
        }
        $s['sitekey'] = sanitize_text_field( wp_unslash( $_POST['sitekey'] ?? '' ) );
        $secret = sanitize_text_field( wp_unslash( $_POST['secret'] ?? '' ) );
        if ( $secret !== '' ) {
            $encrypted = GS_ICT_Crypto::encrypt( $secret );
            if ( ! $encrypted ) { wp_die( 'Secret key kon niet worden versleuteld.' ); }
            $s['secret'] = $encrypted;
        }
        if ( $s['turnstile'] && ( ! $s['sitekey'] || ! $s['secret'] ) ) { wp_die( 'Vul beide Turnstile-sleutels in.' ); }
        if ( in_array( self::ip(), self::ips( $s['block'] ), true ) && ! in_array( self::ip(), self::ips( $s['allow'] ), true ) ) { wp_die( 'Je eigen IP mag niet worden geblokkeerd.' ); }
        update_option( self::OPTION, $s, false );
        GS_ICT_Audit_Log::log( 'login_security_changed', 'Instellingen loginbeveiliging gewijzigd.', 'warning' );
        self::redirect();
    }

    public static function block_ip() {
        self::auth( 'gs_ict_block_ip' );
        $ip = self::ip( wp_unslash( $_POST['ip'] ?? '' ) );
        $s = self::settings();
        if ( ! $ip || $ip === self::ip() || in_array( $ip, self::ips( $s['allow'] ), true ) ) { wp_die( 'Dit IP kan niet worden geblokkeerd.' ); }
        $s['block'] = implode( "\n", array_unique( array_merge( self::ips( $s['block'] ), array( $ip ) ) ) );
        update_option( self::OPTION, $s, false );
        GS_ICT_Audit_Log::log( 'login_ip_manual_block', 'IP handmatig geblokkeerd: ' . $ip, 'warning' );
        self::redirect();
    }

    public static function unblock_ip() {
        self::auth( 'gs_ict_unblock_ip' );
        $ip = self::ip( wp_unslash( $_POST['ip'] ?? '' ) );
        if ( ! $ip ) { wp_die( 'Ongeldig IP.' ); }
        $s = self::settings();
        $s['block'] = implode( "\n", array_diff( self::ips( $s['block'] ), array( $ip ) ) );
        update_option( self::OPTION, $s, false );
        delete_transient( self::key( 'block', $ip ) );
        delete_transient( self::key( 'ip', $ip ) );
        GS_ICT_Audit_Log::log( 'login_ip_unblocked', 'IP vrijgegeven: ' . $ip );
        self::redirect();
    }

    public static function page() {
        if ( ! current_user_can( 'manage_options' ) ) { wp_die( 'Onvoldoende rechten.' ); }
        $s = self::settings();
        ?>
        <div class="wrap gs-ict-wrap"><h1>GS ICT – Loginbeveiliging</h1>
        <p>Huidig IP: <code><?php echo esc_html( self::ip() ); ?></code>. Gebruik alleen bij een correct ingesteld client-IP op de server. Een allowlist omzeilt IP-blokkades, niet 2FA.</p>
        <form class="gs-ict-panel" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
        <input type="hidden" name="action" value="gs_ict_login_settings"><?php wp_nonce_field( 'gs_ict_login_settings' ); ?>
        <h2>Brute-forcebeveiliging</h2>
        <?php foreach ( array( 'enabled' => 'Automatische tijdelijke IP-blokkades', 'distributed' => 'Waarschuwen bij 10 mislukte logins per site of 5 per opgegeven account binnen een uur', 'xmlrpc' => 'XML-RPC-authenticatie uitschakelen', 'generic' => 'Algemene loginfoutmeldingen' ) as $key => $label ) : ?>
        <p><label><input type="checkbox" name="<?php echo esc_attr( $key ); ?>" value="1" <?php checked( $s[$key] ); ?>> <?php echo esc_html( $label ); ?></label></p>
        <?php endforeach; ?>
        <?php foreach ( array( 'limit' => 'Maximaal aantal pogingen', 'window' => 'Tijdvenster in minuten', 'duration' => 'Blokkeerduur in minuten' ) as $key => $label ) : ?>
        <p><label><?php echo esc_html( $label ); ?> <input type="number" name="<?php echo esc_attr( $key ); ?>" min="1" value="<?php echo esc_attr( $s[$key] ); ?>"></label></p>
        <?php endforeach; ?>
        <h2>IP-blocklist en allowlist</h2>
        <?php foreach ( array( 'block' => 'Blocklist', 'allow' => 'Allowlist' ) as $key => $label ) : ?>
        <p><label><?php echo esc_html( $label ); ?> (één IPv4- of IPv6-adres per regel)<br><textarea class="large-text code" rows="5" name="<?php echo esc_attr( $key ); ?>"><?php echo esc_textarea( $s[$key] ); ?></textarea></label></p>
        <?php endforeach; ?>
        <h2>Cloudflare Turnstile</h2>
        <p>Optioneel voor de standaard WordPress-login. Bij een storing wordt de login geweigerd. Test eerst op staging.</p>
        <p><label><input type="checkbox" name="turnstile" value="1" <?php checked( $s['turnstile'] ); ?>> Turnstile inschakelen</label></p>
        <p><label>Site key <input class="regular-text" name="sitekey" value="<?php echo esc_attr( $s['sitekey'] ); ?>"></label></p>
        <p><label>Secret key <input class="regular-text" type="password" name="secret" autocomplete="new-password" placeholder="<?php echo $s['secret'] ? 'Opgeslagen – leeg laten om te behouden' : ''; ?>"></label></p>
        <?php submit_button( 'Instellingen opslaan' ); ?></form>
        <form class="gs-ict-panel" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
        <h2>IP vrijgeven</h2><input type="hidden" name="action" value="gs_ict_unblock_ip"><?php wp_nonce_field( 'gs_ict_unblock_ip' ); ?>
        <input name="ip" required placeholder="IPv4 of IPv6"><?php submit_button( 'Vrijgeven', 'secondary', 'submit', false ); ?>
        <p>Noodstop via wp-config.php: <code>define( 'GS_ICT_DISABLE_LOGIN_SECURITY', true );</code></p>
        </form></div>
        <?php
    }
}
