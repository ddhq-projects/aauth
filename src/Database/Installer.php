<?php

declare(strict_types=1);

namespace AAuth\Database;

final class Installer
{
    public const SCHEMA_VERSION = '4';

    public function install(): void
    {
        global $wpdb;

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        $charset = $wpdb->get_charset_collate();
        $audit = $wpdb->prefix . 'aauth_audit';
        $magicLinks = $wpdb->prefix . 'aauth_magic_links';
        $identities = $wpdb->prefix . 'aauth_identities';
        $socialFlows = $wpdb->prefix . 'aauth_social_flows';

        dbDelta("CREATE TABLE {$audit} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            event varchar(64) NOT NULL,
            user_id bigint(20) unsigned NULL,
            actor_ip varchar(45) NULL,
            meta_json longtext NULL,
            created_at datetime NOT NULL,
            PRIMARY KEY  (id),
            KEY event_created (event,created_at),
            KEY user_created (user_id,created_at)
        ) {$charset};");

        dbDelta("CREATE TABLE {$magicLinks} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            user_id bigint(20) unsigned NOT NULL,
            token_hash char(64) NOT NULL,
            purpose varchar(32) NOT NULL,
            redirect_to text NULL,
            ua_hash char(64) NULL,
            ip varchar(45) NULL,
            created_at datetime NOT NULL,
            expires_at datetime NOT NULL,
            consumed_at datetime NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY token_hash (token_hash),
            KEY user_expires (user_id,expires_at),
            KEY expires_at (expires_at)
        ) {$charset};");

        dbDelta("CREATE TABLE {$identities} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            user_id bigint(20) unsigned NOT NULL,
            provider varchar(32) NOT NULL,
            issuer varchar(191) NOT NULL,
            subject varchar(191) NOT NULL,
            identity_key char(64) NOT NULL,
            display_name varchar(255) NULL,
            avatar_url text NULL,
            source varchar(32) NOT NULL DEFAULT 'social',
            created_at datetime NOT NULL,
            updated_at datetime NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY identity_key (identity_key),
            KEY user_provider (user_id,provider)
        ) {$charset};");

        dbDelta("CREATE TABLE {$socialFlows} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            flow_id varchar(64) NOT NULL,
            provider varchar(32) NOT NULL,
            intent varchar(16) NOT NULL,
            delivery varchar(16) NOT NULL,
            state_hash char(64) NOT NULL,
            redirect_to text NULL,
            user_id bigint(20) unsigned NULL,
            browser_hash char(64) NULL,
            code_challenge varchar(128) NULL,
            storage_json longtext NULL,
            created_at datetime NOT NULL,
            expires_at datetime NOT NULL,
            consumed_at datetime NULL,
            handoff_hash char(64) NULL,
            handoff_user_id bigint(20) unsigned NULL,
            handoff_expires_at datetime NULL,
            handoff_consumed_at datetime NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY flow_id (flow_id),
            UNIQUE KEY state_hash (state_hash),
            KEY handoff_hash (handoff_hash),
            KEY expires_at (expires_at)
        ) {$charset};");

        update_option('aauth_schema_version', self::SCHEMA_VERSION, false);
    }

    public function maybeUpgrade(): void
    {
        if (get_option('aauth_schema_version') !== self::SCHEMA_VERSION) {
            $this->install();
        }
    }
}
