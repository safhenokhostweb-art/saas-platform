<?php

return [

    'ssh' => [
        'timeout_connect' => env('CI_SSH_TIMEOUT_CONNECT', 10),
        'timeout_execute'  => env('CI_SSH_TIMEOUT_EXECUTE', 1800),
        'timeout_upload'   => env('CI_SSH_TIMEOUT_UPLOAD', 1800),
    ],

    'upload' => [
        'chunk_size_bytes' => 4 * 1024 * 1024,
        'kbps_limit'       => env('CI_UPLOAD_KBPS_LIMIT', 0),
        'retry_attempts'   => 3,
        'retry_delay_ms'   => 2000,
    ],

    'package' => [
        'arvan_prefix'              => env('CI_PACKAGE_ARVAN_PREFIX', 'saas-platform/releases/customer-site'),
        'local_temp_path'           => storage_path('app/install-packages'),
        'customer_site_source_path' => env('CI_CUSTOMER_SITE_SOURCE_PATH', '/var/www/customer-site'),
        'deployment_artifacts_dir'  => env('CI_CUSTOMER_SITE_ARTIFACTS_DIR', '/var/www/deployment-system/persistent/storage/app/artifacts/customer-site'),
    ],

    'encryption' => [
        'algorithm'        => 'aes-256-gcm',
        'master_key_env'   => 'INSTALLER_MASTER_KEY',
    ],

    'pipeline' => [
        'redis_progress_ttl' => 86400,
        'resume_enabled'     => true,
    ],

    /*
     * Phase 14-B1 — single driver registry. Previously this file had two
     * parallel registries ('drivers' for CustomerRemoteServer and
     * 'deployment_drivers' for DeploymentTarget) that could disagree about
     * which server types were registered — this was the root cause of the
     * "No driver registered for server type: cpanel" incident (Installation
     * #44), because the legacy lookup never saw the cpanel/directadmin
     * entries the newer one already had.
     *
     * DriverFactory is now the ONLY class that reads this key. Do not add a
     * second registry — add the driver here and mark it implemented in
     * App\Services\CustomerInstallation\Enums\DriverType::isImplemented().
     *
     * 'ssh', 'cpanel', and 'fake' are implemented (Phase 14-C added cpanel,
     * over SSH transport — see CpanelDeploymentDriver's docblock).
     * directadmin/sftp/docker are registered (so DriverFactory can report a
     * precise "not yet implemented" error) but are architecture stubs — see
     * each class's docblock in App\Services\CustomerInstallation\Drivers.
     */
    'drivers' => [
        'ssh'         => \App\Services\CustomerInstallation\Drivers\SshRemoteDriver::class,
        'cpanel'      => \App\Services\CustomerInstallation\Drivers\CpanelDeploymentDriver::class,
        'directadmin' => \App\Services\CustomerInstallation\Drivers\DirectAdminDeploymentDriver::class,
        'sftp'        => \App\Services\CustomerInstallation\Drivers\SftpDeploymentDriver::class,
        'docker'      => \App\Services\CustomerInstallation\Drivers\DockerDeploymentDriver::class,
        'fake'        => \App\Services\CustomerInstallation\Drivers\FakeRemoteDriver::class,
    ],

    'required_php_extensions' => [
        'bcmath', 'ctype', 'curl', 'dom', 'fileinfo', 'gd',
        'intl', 'json', 'mbstring', 'openssl', 'pdo', 'pdo_mysql',
        'redis', 'tokenizer', 'xml', 'zip', 'pcntl', 'posix',
    ],

    'disk_minimums' => [
        'web_root_bytes' => 2 * 1024 * 1024 * 1024,
        'tmp_bytes'      => 512 * 1024 * 1024,
    ],

    /*
     * DNS Provider configuration for automatic subdomain management.
     * Token and root_domain are stored in dns_provider_settings table (encrypted).
     * These config values control pipeline behavior only — not the provider credentials.
     */
    'dns' => [
        'skip_propagation'        => env('CI_DNS_SKIP_PROPAGATION', false),
        'propagation_max_wait_sec' => (int) env('CI_DNS_PROPAGATION_WAIT', 300),
        'propagation_poll_sec'    => (int) env('CI_DNS_PROPAGATION_POLL', 15),
    ],

    'nginx' => [
        'ssl_cert'           => env('CI_NGINX_SSL_CERT', '/etc/ssl/safhenokhost/safhenokhost.crt'),
        'ssl_key'            => env('CI_NGINX_SSL_KEY',  '/etc/ssl/safhenokhost/safhenokhost.key'),
        'fpm_socket_fallback' => env('CI_NGINX_FPM_SOCKET', '/run/php/php8.3-fpm.sock'),
    ],

    /*
     * Phase 14-F2 — cPanel UAPI client settings (CpanelUapiClient).
     * uapi_port is deliberately independent of CustomerRemoteServer::port,
     * which is the SSH port (Phase 14-C/14-F1 decision) — cPanel's UAPI
     * port is standard across installs and almost never customized, unlike
     * SSH, so a fixed config default avoids needing a second port column.
     */
    'cpanel' => [
        'uapi_port'       => (int) env('CI_CPANEL_UAPI_PORT', 2083),
        'uapi_timeout'    => (int) env('CI_CPANEL_UAPI_TIMEOUT', 30),
        'uapi_verify_ssl' => env('CI_CPANEL_UAPI_VERIFY_SSL', true),

        /*
         * Phase 15-G — Part 1: CpanelUapiClient retry policy. Applies
         * uniformly to every UAPI-based provisioner (SSL, domain, database,
         * cron, queue) since they all funnel through the same client. Only
         * transport-level failures (connection/timeout, temporary HTTP 5xx)
         * are retried — see CpanelUapiClient::call()'s docblock for why
         * auth/permission/business errors are never retried. Conservative
         * defaults: 2 attempts total (1 retry), 300ms apart.
         */
        'uapi_retry_attempts' => (int) env('CI_CPANEL_UAPI_RETRY_ATTEMPTS', 2),
        'uapi_retry_delay'    => (int) env('CI_CPANEL_UAPI_RETRY_DELAY_MS', 300),
    ],

    /*
     * Phase 15-B1/15-B2 — SSL provisioning settings.
     *
     * certbot_bin: allows an operator to point at a non-PATH certbot binary
     * (e.g. a snap/venv install path) without a code change.
     *
     * cpanel_autossl_enabled: CpanelSslProvisioner calls UAPI SSL module
     * functions (`start_autossl_check`, `list_certs`) whose exact names have
     * NOT been verified against a live cPanel account (see
     * CpanelSslProvisioner's docblock) — every call already degrades
     * gracefully on any failure, but this flag is a zero-deploy escape hatch:
     * if those UAPI calls turn out wrong on a specific cPanel version in
     * production, an operator can disable AutoSSL provisioning entirely via
     * this env var (no code change, no redeploy) until the correct function
     * names are confirmed and the code updated.
     */
    'ssl' => [
        'certbot_bin'            => env('CI_CERTBOT_BIN', 'certbot'),
        'cpanel_autossl_enabled' => env('CI_CPANEL_AUTOSSL_ENABLED', true),
    ],

];
