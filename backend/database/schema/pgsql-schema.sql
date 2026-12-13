--
-- PostgreSQL database dump
--


-- Dumped from database version 16.16 (Ubuntu 16.16-0ubuntu0.24.04.1)
-- Dumped by pg_dump version 17.12 (Debian 17.12-0+deb13u1)

SET statement_timeout = 0;
SET lock_timeout = 0;
SET idle_in_transaction_session_timeout = 0;
SET transaction_timeout = 0;
SET client_encoding = 'UTF8';
SET standard_conforming_strings = on;
SELECT pg_catalog.set_config('search_path', '', false);
SET check_function_bodies = false;
SET xmloption = content;
SET client_min_messages = warning;
SET row_security = off;

--
-- Name: public; Type: SCHEMA; Schema: -; Owner: -
--

-- *not* creating schema, since initdb creates it


--
-- Name: SCHEMA public; Type: COMMENT; Schema: -; Owner: -
--

COMMENT ON SCHEMA public IS '';


--
-- Name: pg_trgm; Type: EXTENSION; Schema: -; Owner: -
--

CREATE EXTENSION IF NOT EXISTS pg_trgm WITH SCHEMA public;


--
-- Name: EXTENSION pg_trgm; Type: COMMENT; Schema: -; Owner: -
--

COMMENT ON EXTENSION pg_trgm IS 'text similarity measurement and index searching based on trigrams';


--
-- Name: unaccent; Type: EXTENSION; Schema: -; Owner: -
--

CREATE EXTENSION IF NOT EXISTS unaccent WITH SCHEMA public;


--
-- Name: EXTENSION unaccent; Type: COMMENT; Schema: -; Owner: -
--

COMMENT ON EXTENSION unaccent IS 'text search dictionary that removes accents';


SET default_tablespace = '';

SET default_table_access_method = heap;

--
-- Name: account_delete_requests; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.account_delete_requests (
    id bigint NOT NULL,
    user_id bigint NOT NULL,
    status character varying(255) DEFAULT 'new'::character varying NOT NULL,
    reason text,
    notified_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: account_delete_requests_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.account_delete_requests_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: account_delete_requests_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.account_delete_requests_id_seq OWNED BY public.account_delete_requests.id;


--
-- Name: account_link_audits; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.account_link_audits (
    id bigint NOT NULL,
    user_id bigint NOT NULL,
    linked_from_user_id bigint,
    provider character varying(32) NOT NULL,
    provider_user_id character varying(128),
    method character varying(32) DEFAULT 'link_code'::character varying NOT NULL,
    link_code_id bigint,
    ip character varying(64),
    user_agent character varying(255),
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: account_link_audits_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.account_link_audits_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: account_link_audits_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.account_link_audits_id_seq OWNED BY public.account_link_audits.id;


--
-- Name: account_link_codes; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.account_link_codes (
    id bigint NOT NULL,
    user_id bigint NOT NULL,
    code_hash character varying(64) NOT NULL,
    target_provider character varying(255),
    expires_at timestamp(0) without time zone NOT NULL,
    consumed_at timestamp(0) without time zone,
    consumed_by_user_id bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: account_link_codes_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.account_link_codes_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: account_link_codes_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.account_link_codes_id_seq OWNED BY public.account_link_codes.id;


--
-- Name: account_links; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.account_links (
    id bigint NOT NULL,
    user_id bigint NOT NULL,
    provider character varying(255) NOT NULL,
    provider_user_id character varying(255) NOT NULL,
    provider_username character varying(255),
    provider_email character varying(255),
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    source character varying(255),
    merged_from_user_id bigint
);


--
-- Name: account_links_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.account_links_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: account_links_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.account_links_id_seq OWNED BY public.account_links.id;


--
-- Name: activity_hr_samples; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.activity_hr_samples (
    id bigint NOT NULL,
    session_id bigint NOT NULL,
    t_offset_sec integer NOT NULL,
    bpm smallint NOT NULL
);


--
-- Name: activity_hr_samples_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.activity_hr_samples_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: activity_hr_samples_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.activity_hr_samples_id_seq OWNED BY public.activity_hr_samples.id;


--
-- Name: activity_jump_events; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.activity_jump_events (
    id bigint NOT NULL,
    session_id bigint NOT NULL,
    t_offset_ms integer NOT NULL,
    height_cm numeric(5,1),
    type character varying(32)
);


--
-- Name: activity_jump_events_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.activity_jump_events_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: activity_jump_events_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.activity_jump_events_id_seq OWNED BY public.activity_jump_events.id;


--
-- Name: activity_record_prompts; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.activity_record_prompts (
    id bigint NOT NULL,
    occurrence_id bigint NOT NULL,
    user_id bigint NOT NULL,
    sent_at timestamp(0) without time zone NOT NULL
);


--
-- Name: activity_record_prompts_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.activity_record_prompts_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: activity_record_prompts_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.activity_record_prompts_id_seq OWNED BY public.activity_record_prompts.id;


--
-- Name: activity_sessions; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.activity_sessions (
    id bigint NOT NULL,
    user_id bigint NOT NULL,
    occurrence_id bigint,
    device_id bigint,
    direction character varying(255),
    status character varying(255) DEFAULT 'live'::character varying NOT NULL,
    started_at timestamp(0) without time zone NOT NULL,
    ended_at timestamp(0) without time zone,
    duration_sec integer,
    avg_hr smallint,
    max_hr smallint,
    min_hr smallint,
    time_in_zone jsonb,
    load_score numeric(8,2),
    samples_count integer DEFAULT 0 NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    calories_kcal numeric(7,2),
    jump_count integer DEFAULT 0 NOT NULL,
    jump_avg_height_cm numeric(5,1),
    jump_max_height_cm numeric(5,1),
    tracked_capabilities jsonb,
    calorie_source character varying(20),
    steps integer,
    jump_count_expected integer,
    jump_count_mismatch integer,
    source character varying(255) DEFAULT 'watch'::character varying NOT NULL,
    external_workout_id character varying(255),
    client_uuid character varying(64),
    finalized_at timestamp(0) with time zone
);


--
-- Name: activity_sessions_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.activity_sessions_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: activity_sessions_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.activity_sessions_id_seq OWNED BY public.activity_sessions.id;


--
-- Name: admin_audits; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.admin_audits (
    id bigint NOT NULL,
    actor_user_id bigint NOT NULL,
    action character varying(64) NOT NULL,
    target_type character varying(64),
    target_id bigint,
    ip character varying(64),
    user_agent character varying(255),
    meta json,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    admin_user_id bigint
);


--
-- Name: admin_audits_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.admin_audits_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: admin_audits_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.admin_audits_id_seq OWNED BY public.admin_audits.id;


--
-- Name: app_settings; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.app_settings (
    id bigint NOT NULL,
    key character varying(255) NOT NULL,
    value text,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: app_settings_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.app_settings_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: app_settings_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.app_settings_id_seq OWNED BY public.app_settings.id;


--
-- Name: athlete_devices; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.athlete_devices (
    id bigint NOT NULL,
    user_id bigint NOT NULL,
    name character varying(255) NOT NULL,
    protocol character varying(255) DEFAULT 'ble_hrp'::character varying NOT NULL,
    ble_identifier character varying(255),
    model character varying(255),
    last_connected_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    auto_start boolean DEFAULT true NOT NULL
);


--
-- Name: athlete_devices_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.athlete_devices_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: athlete_devices_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.athlete_devices_id_seq OWNED BY public.athlete_devices.id;


--
-- Name: athlete_profiles; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.athlete_profiles (
    id bigint NOT NULL,
    user_id bigint NOT NULL,
    resting_hr smallint,
    max_hr smallint,
    weight_kg numeric(5,2),
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    reach_classic_cm smallint,
    reach_beach_cm smallint,
    jump_height_coeff numeric(4,3),
    preferred_device_type character varying(255),
    preferred_device_id bigint
);


--
-- Name: athlete_profiles_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.athlete_profiles_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: athlete_profiles_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.athlete_profiles_id_seq OWNED BY public.athlete_profiles.id;


--
-- Name: auth_login_events; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.auth_login_events (
    id bigint NOT NULL,
    provider character varying(20) NOT NULL,
    outcome character varying(20) NOT NULL,
    reason character varying(160),
    created_at timestamp(0) without time zone DEFAULT CURRENT_TIMESTAMP NOT NULL
);


--
-- Name: auth_login_events_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.auth_login_events_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: auth_login_events_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.auth_login_events_id_seq OWNED BY public.auth_login_events.id;


--
-- Name: biometric_devices; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.biometric_devices (
    id bigint NOT NULL,
    user_id bigint NOT NULL,
    token_hash character varying(64) NOT NULL,
    label character varying(120),
    last_used_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: biometric_devices_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.biometric_devices_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: biometric_devices_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.biometric_devices_id_seq OWNED BY public.biometric_devices.id;


--
-- Name: brands; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.brands (
    id bigint NOT NULL,
    slug character varying(255) NOT NULL,
    ua_suffix character varying(255) NOT NULL,
    display_name character varying(255) NOT NULL,
    site_title character varying(255),
    logo_day_path character varying(255),
    logo_night_path character varying(255),
    og_image_path character varying(255),
    is_default boolean DEFAULT false NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    app_icon_path character varying(255),
    theme json,
    menu json
);


--
-- Name: brands_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.brands_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: brands_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.brands_id_seq OWNED BY public.brands.id;


--
-- Name: broadcast_channels; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.broadcast_channels (
    id bigint NOT NULL,
    organizer_id bigint NOT NULL,
    platform character varying(20) NOT NULL,
    label character varying(100),
    server_url character varying(300) NOT NULL,
    stream_key text NOT NULL,
    is_default boolean DEFAULT false NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: broadcast_channels_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.broadcast_channels_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: broadcast_channels_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.broadcast_channels_id_seq OWNED BY public.broadcast_channels.id;


--
-- Name: broadcast_court_overrides; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.broadcast_court_overrides (
    id bigint NOT NULL,
    court_id bigint NOT NULL,
    stream_urls json,
    manual_mode character varying(16),
    manual_mode_at timestamp(0) without time zone,
    manual_match_id bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: broadcast_court_overrides_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.broadcast_court_overrides_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: broadcast_court_overrides_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.broadcast_court_overrides_id_seq OWNED BY public.broadcast_court_overrides.id;


--
-- Name: broadcast_destinations; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.broadcast_destinations (
    id bigint NOT NULL,
    court_id bigint NOT NULL,
    platform character varying(20) NOT NULL,
    label character varying(100),
    server_url character varying(300),
    stream_key text,
    is_default boolean DEFAULT false NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    channel_id bigint
);


--
-- Name: broadcast_destinations_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.broadcast_destinations_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: broadcast_destinations_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.broadcast_destinations_id_seq OWNED BY public.broadcast_destinations.id;


--
-- Name: broadcast_links; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.broadcast_links (
    id bigint NOT NULL,
    event_id bigint NOT NULL,
    occurrence_id bigint,
    court_id bigint,
    role character varying(16) NOT NULL,
    token character varying(64) NOT NULL,
    label character varying(100),
    created_by_user_id bigint,
    expires_at timestamp(0) without time zone,
    revoked_at timestamp(0) without time zone,
    last_used_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    assigned_user_id bigint,
    last_actor_name character varying(80),
    last_actor_user_id bigint,
    last_actor_at timestamp(0) with time zone
);


--
-- Name: broadcast_links_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.broadcast_links_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: broadcast_links_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.broadcast_links_id_seq OWNED BY public.broadcast_links.id;


--
-- Name: broadcast_recipients; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.broadcast_recipients (
    id bigint NOT NULL,
    broadcast_id bigint NOT NULL,
    user_id bigint NOT NULL,
    user_notification_id bigint,
    status character varying(32) DEFAULT 'pending'::character varying NOT NULL,
    error text,
    meta json,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: broadcast_recipients_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.broadcast_recipients_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: broadcast_recipients_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.broadcast_recipients_id_seq OWNED BY public.broadcast_recipients.id;


--
-- Name: broadcast_settings; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.broadcast_settings (
    id bigint NOT NULL,
    event_id bigint NOT NULL,
    occurrence_id bigint,
    theme json,
    splash json,
    summary_mode character varying(16) DEFAULT 'every_set'::character varying NOT NULL,
    set_summary_seconds smallint DEFAULT '15'::smallint NOT NULL,
    match_summary_seconds smallint DEFAULT '60'::smallint NOT NULL,
    aspect character varying(8) DEFAULT '16:9'::character varying NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: broadcast_settings_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.broadcast_settings_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: broadcast_settings_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.broadcast_settings_id_seq OWNED BY public.broadcast_settings.id;


--
-- Name: broadcast_team_styles; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.broadcast_team_styles (
    id bigint NOT NULL,
    event_team_id bigint NOT NULL,
    color character varying(9),
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    short_name character varying(4)
);


--
-- Name: broadcast_team_styles_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.broadcast_team_styles_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: broadcast_team_styles_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.broadcast_team_styles_id_seq OWNED BY public.broadcast_team_styles.id;


--
-- Name: broadcasts; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.broadcasts (
    id bigint NOT NULL,
    created_by bigint NOT NULL,
    name character varying(255) NOT NULL,
    title character varying(500),
    body text,
    image_url character varying(2048),
    button_text character varying(255),
    button_url character varying(2048),
    filters_json json,
    channels_json json,
    status character varying(32) DEFAULT 'draft'::character varying NOT NULL,
    scheduled_at timestamp(0) without time zone,
    started_at timestamp(0) without time zone,
    sent_at timestamp(0) without time zone,
    meta json,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: broadcasts_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.broadcasts_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: broadcasts_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.broadcasts_id_seq OWNED BY public.broadcasts.id;


--
-- Name: cache; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.cache (
    key character varying(255) NOT NULL,
    value text NOT NULL,
    expiration integer NOT NULL
);


--
-- Name: cache_locks; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.cache_locks (
    key character varying(255) NOT NULL,
    owner character varying(255) NOT NULL,
    expiration integer NOT NULL
);


--
-- Name: channel_bind_requests; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.channel_bind_requests (
    id bigint NOT NULL,
    user_id bigint NOT NULL,
    platform character varying(32) NOT NULL,
    token character varying(128) NOT NULL,
    status character varying(32) DEFAULT 'pending'::character varying NOT NULL,
    expires_at timestamp(0) without time zone,
    meta json,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: channel_bind_requests_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.channel_bind_requests_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: channel_bind_requests_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.channel_bind_requests_id_seq OWNED BY public.channel_bind_requests.id;


--
-- Name: channel_publish_logs; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.channel_publish_logs (
    id bigint NOT NULL,
    event_id bigint NOT NULL,
    occurrence_id bigint NOT NULL,
    channel_id bigint NOT NULL,
    platform character varying(20) NOT NULL,
    action character varying(20) NOT NULL,
    notification_type character varying(50) DEFAULT 'registration_open'::character varying NOT NULL,
    error text,
    meta json,
    created_at timestamp(0) without time zone DEFAULT CURRENT_TIMESTAMP NOT NULL
);


--
-- Name: channel_publish_logs_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.channel_publish_logs_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: channel_publish_logs_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.channel_publish_logs_id_seq OWNED BY public.channel_publish_logs.id;


--
-- Name: cities; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.cities (
    id bigint NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    name character varying(255),
    region character varying(255),
    country_code character varying(2),
    timezone character varying(64),
    lat numeric(10,7),
    lon numeric(10,7),
    population integer,
    geoname_id bigint,
    is_featured boolean DEFAULT false NOT NULL,
    source character varying(30),
    created_by bigint
);


--
-- Name: cities_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.cities_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: cities_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.cities_id_seq OWNED BY public.cities.id;


--
-- Name: city_additions; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.city_additions (
    id bigint NOT NULL,
    user_id bigint,
    city_id bigint,
    geoname_id bigint,
    country_code character varying(2),
    query character varying(120),
    status character varying(20) DEFAULT 'created'::character varying NOT NULL,
    meta json,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: city_additions_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.city_additions_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: city_additions_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.city_additions_id_seq OWNED BY public.city_additions.id;


--
-- Name: city_aliases; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.city_aliases (
    id bigint NOT NULL,
    city_id bigint NOT NULL,
    alias character varying(120) NOT NULL,
    alias_norm character varying(120) NOT NULL,
    locale character varying(5) DEFAULT 'ru'::character varying NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: city_aliases_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.city_aliases_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: city_aliases_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.city_aliases_id_seq OWNED BY public.city_aliases.id;


--
-- Name: club_organizer_trust; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.club_organizer_trust (
    id bigint NOT NULL,
    location_id bigint NOT NULL,
    organizer_id bigint NOT NULL,
    trust_level character varying(20) DEFAULT 'prepaid_only'::character varying NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: club_organizer_trust_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.club_organizer_trust_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: club_organizer_trust_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.club_organizer_trust_id_seq OWNED BY public.club_organizer_trust.id;


--
-- Name: countries; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.countries (
    code character varying(2) NOT NULL,
    name_ru character varying(120) NOT NULL,
    name_en character varying(120) NOT NULL,
    alt_ru character varying(120),
    alt_en character varying(120),
    is_active boolean DEFAULT false NOT NULL,
    source character varying(20) DEFAULT 'cldr'::character varying NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: coupon_templates; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.coupon_templates (
    id bigint NOT NULL,
    organizer_id bigint NOT NULL,
    name character varying(150) NOT NULL,
    description text,
    event_ids json,
    valid_from date,
    valid_until date,
    discount_pct smallint NOT NULL,
    uses_per_coupon smallint DEFAULT '1'::smallint NOT NULL,
    cancel_hours_before smallint DEFAULT '0'::smallint NOT NULL,
    transfer_enabled boolean DEFAULT false NOT NULL,
    issue_limit integer,
    issued_count integer DEFAULT 0 NOT NULL,
    is_active boolean DEFAULT true NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: coupon_templates_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.coupon_templates_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: coupon_templates_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.coupon_templates_id_seq OWNED BY public.coupon_templates.id;


--
-- Name: coupons; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.coupons (
    id bigint NOT NULL,
    user_id bigint NOT NULL,
    template_id bigint NOT NULL,
    organizer_id bigint NOT NULL,
    code character varying(32) NOT NULL,
    starts_at date,
    expires_at date,
    uses_total smallint NOT NULL,
    uses_used smallint DEFAULT '0'::smallint NOT NULL,
    uses_remaining smallint NOT NULL,
    status character varying(20) DEFAULT 'active'::character varying NOT NULL,
    issued_by bigint,
    issue_channel character varying(20),
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: coupons_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.coupons_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: coupons_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.coupons_id_seq OWNED BY public.coupons.id;


--
-- Name: court_bookings; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.court_bookings (
    id bigint NOT NULL,
    court_id bigint NOT NULL,
    user_id bigint,
    event_id bigint,
    occurrence_id bigint,
    starts_at timestamp(0) without time zone NOT NULL,
    ends_at timestamp(0) without time zone NOT NULL,
    status character varying(20) DEFAULT 'pending'::character varying NOT NULL,
    price_total numeric(8,2),
    payment_mode character varying(20) DEFAULT 'on_site'::character varying NOT NULL,
    expires_at timestamp(0) without time zone,
    cancelled_by character varying(10),
    cancel_reason text,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    guest_name character varying(150),
    guest_phone character varying(30),
    title character varying(150),
    color character varying(7),
    parent_booking_id bigint,
    reminded_24h_at timestamp(0) without time zone,
    reminded_2h_at timestamp(0) without time zone,
    source character varying(16),
    rental_client_id bigint,
    guest_email character varying(190),
    order_token character varying(48),
    guest_comment text,
    guest_locale character varying(5)
);


--
-- Name: court_bookings_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.court_bookings_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: court_bookings_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.court_bookings_id_seq OWNED BY public.court_bookings.id;


--
-- Name: court_price_rules; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.court_price_rules (
    id bigint NOT NULL,
    direction_id bigint NOT NULL,
    court_id bigint,
    day_of_week smallint,
    starts_at time(0) without time zone,
    ends_at time(0) without time zone,
    price_per_hour numeric(8,2) NOT NULL,
    priority smallint DEFAULT '0'::smallint NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: court_price_rules_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.court_price_rules_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: court_price_rules_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.court_price_rules_id_seq OWNED BY public.court_price_rules.id;


--
-- Name: device_tokens; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.device_tokens (
    id bigint NOT NULL,
    user_id bigint NOT NULL,
    platform character varying(16) NOT NULL,
    token character varying(512) NOT NULL,
    is_active boolean DEFAULT true NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    push_provider character varying(16) DEFAULT 'apns'::character varying NOT NULL
);


--
-- Name: device_tokens_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.device_tokens_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: device_tokens_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.device_tokens_id_seq OWNED BY public.device_tokens.id;


--
-- Name: event_channel_messages; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.event_channel_messages (
    id bigint NOT NULL,
    event_id bigint NOT NULL,
    occurrence_id bigint,
    channel_id bigint NOT NULL,
    platform character varying(32) NOT NULL,
    external_chat_id character varying(191),
    external_message_id character varying(191),
    notification_type character varying(32) DEFAULT 'registration_open'::character varying NOT NULL,
    last_payload_hash character varying(64),
    sent_at timestamp(0) without time zone,
    last_synced_at timestamp(0) without time zone,
    meta json,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    announcement_finalized_at timestamp(0) without time zone
);


--
-- Name: event_channel_messages_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.event_channel_messages_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: event_channel_messages_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.event_channel_messages_id_seq OWNED BY public.event_channel_messages.id;


--
-- Name: event_courts; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.event_courts (
    id bigint NOT NULL,
    event_id bigint NOT NULL,
    occurrence_id bigint,
    name character varying(100) NOT NULL,
    sort_order smallint DEFAULT '0'::smallint NOT NULL,
    is_active boolean DEFAULT true NOT NULL,
    channel_key character varying(32) NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: event_courts_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.event_courts_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: event_courts_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.event_courts_id_seq OWNED BY public.event_courts.id;


--
-- Name: event_drafts; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.event_drafts (
    id bigint NOT NULL,
    user_id bigint NOT NULL,
    step smallint DEFAULT '1'::smallint NOT NULL,
    payload text NOT NULL,
    created_at timestamp(0) with time zone,
    updated_at timestamp(0) with time zone
);


--
-- Name: event_drafts_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.event_drafts_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: event_drafts_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.event_drafts_id_seq OWNED BY public.event_drafts.id;


--
-- Name: event_game_settings; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.event_game_settings (
    id bigint NOT NULL,
    event_id bigint NOT NULL,
    subtype character varying(10) NOT NULL,
    libero_mode character varying(20),
    min_players smallint,
    max_players smallint,
    allow_girls boolean DEFAULT false NOT NULL,
    girls_max smallint,
    positions jsonb,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    gender_policy character varying(32),
    gender_limited_side character varying(16),
    gender_limited_max integer,
    gender_limited_positions jsonb,
    teams_count integer DEFAULT 2 NOT NULL,
    gender_limited_reg_starts_days_before smallint,
    reserve_players_max smallint,
    registration_without_positions boolean DEFAULT false NOT NULL,
    track_lineup boolean DEFAULT false NOT NULL,
    registration_by_roles boolean DEFAULT false NOT NULL,
    auto_quorum_enabled boolean DEFAULT false NOT NULL,
    auto_quorum_players_per_team smallint,
    auto_quorum_max_teams smallint
);


--
-- Name: event_game_settings_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.event_game_settings_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: event_game_settings_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.event_game_settings_id_seq OWNED BY public.event_game_settings.id;


--
-- Name: event_jersey_numbers; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.event_jersey_numbers (
    id bigint NOT NULL,
    event_id bigint NOT NULL,
    user_id bigint NOT NULL,
    number smallint,
    updated_by_user_id bigint,
    updated_by_link_id bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: event_jersey_numbers_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.event_jersey_numbers_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: event_jersey_numbers_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.event_jersey_numbers_id_seq OWNED BY public.event_jersey_numbers.id;


--
-- Name: event_likes; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.event_likes (
    id bigint NOT NULL,
    event_id bigint NOT NULL,
    user_id bigint NOT NULL,
    created_at timestamp(0) without time zone,
    occurrence_id bigint
);


--
-- Name: event_likes_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.event_likes_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: event_likes_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.event_likes_id_seq OWNED BY public.event_likes.id;


--
-- Name: event_notification_channels; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.event_notification_channels (
    id bigint NOT NULL,
    event_id bigint NOT NULL,
    channel_id bigint NOT NULL,
    notification_type character varying(32) DEFAULT 'registration_open'::character varying NOT NULL,
    use_private_link boolean DEFAULT false NOT NULL,
    silent boolean DEFAULT false NOT NULL,
    update_message boolean DEFAULT true NOT NULL,
    include_image boolean DEFAULT true NOT NULL,
    include_registered_list boolean DEFAULT true NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    message_thread_id bigint,
    repeat_interval_days smallint,
    include_description boolean
);


--
-- Name: event_notification_channels_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.event_notification_channels_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: event_notification_channels_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.event_notification_channels_id_seq OWNED BY public.event_notification_channels.id;


--
-- Name: event_occurrence_game_settings; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.event_occurrence_game_settings (
    id bigint NOT NULL,
    occurrence_id bigint NOT NULL,
    subtype character varying(10),
    libero_mode character varying(20),
    min_players smallint,
    max_players smallint,
    teams_count integer,
    positions jsonb,
    allow_girls boolean,
    girls_max smallint,
    gender_policy character varying(32),
    gender_limited_side character varying(16),
    gender_limited_max integer,
    gender_limited_positions jsonb,
    gender_limited_reg_starts_days_before smallint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: event_occurrence_game_settings_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.event_occurrence_game_settings_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: event_occurrence_game_settings_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.event_occurrence_game_settings_id_seq OWNED BY public.event_occurrence_game_settings.id;


--
-- Name: event_occurrence_quorum_log; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.event_occurrence_quorum_log (
    id bigint NOT NULL,
    occurrence_id bigint NOT NULL,
    from_teams smallint NOT NULL,
    to_teams smallint NOT NULL,
    total_registered integer NOT NULL,
    promoted_user_ids jsonb,
    created_at timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL
);


--
-- Name: event_occurrence_quorum_log_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.event_occurrence_quorum_log_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: event_occurrence_quorum_log_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.event_occurrence_quorum_log_id_seq OWNED BY public.event_occurrence_quorum_log.id;


--
-- Name: event_occurrence_stats; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.event_occurrence_stats (
    occurrence_id bigint NOT NULL,
    registered_count integer DEFAULT 0 NOT NULL,
    updated_at timestamp(0) without time zone,
    created_at timestamp without time zone
);


--
-- Name: event_occurrence_trainers; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.event_occurrence_trainers (
    id bigint NOT NULL,
    occurrence_id bigint NOT NULL,
    user_id bigint NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: event_occurrence_trainers_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.event_occurrence_trainers_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: event_occurrence_trainers_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.event_occurrence_trainers_id_seq OWNED BY public.event_occurrence_trainers.id;


--
-- Name: event_occurrences; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.event_occurrences (
    id bigint NOT NULL,
    event_id bigint NOT NULL,
    starts_at timestamp(0) without time zone NOT NULL,
    timezone character varying(64) DEFAULT 'UTC'::character varying NOT NULL,
    is_cancelled boolean DEFAULT false NOT NULL,
    cancelled_at timestamp(0) without time zone,
    uniq_key character varying(120) NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    location_id bigint,
    allow_registration boolean,
    max_players integer,
    classic_level_min integer,
    classic_level_max integer,
    beach_level_min integer,
    beach_level_max integer,
    registration_starts_at timestamp with time zone,
    registration_ends_at timestamp with time zone,
    cancel_self_until timestamp with time zone,
    age_policy character varying(16),
    is_snow boolean,
    remind_registration_enabled boolean DEFAULT true NOT NULL,
    remind_registration_minutes_before integer DEFAULT 600 NOT NULL,
    show_participants boolean DEFAULT true NOT NULL,
    duration_sec integer,
    title character varying(255),
    description_html text,
    is_paid boolean,
    price_minor bigint,
    price_currency character varying(3),
    price_text character varying(255),
    payment_method character varying(30),
    payment_link text,
    refund_hours_full smallint,
    refund_hours_partial smallint,
    refund_partial_pct smallint,
    trainer_user_id bigint,
    requires_personal_data boolean,
    child_age_min smallint,
    child_age_max smallint,
    bot_assistant_enabled boolean,
    cancel_self_until_waitlist timestamp(0) without time zone,
    is_individually_edited boolean DEFAULT false NOT NULL,
    cash_payment_reviewed_at timestamp(0) with time zone,
    cash_payment_autoprocessed_at timestamp(0) with time zone,
    cash_payment_reminder_sent_at timestamp(0) with time zone,
    trainer_rating_notified_at timestamp(0) with time zone,
    subscription_registration_starts_at timestamp(0) with time zone,
    subscription_reg_notified_at timestamp(0) with time zone,
    quorum_teams_count smallint,
    quorum_expanded_at timestamp(0) with time zone,
    classic_rating_min numeric(3,2),
    classic_rating_max numeric(3,2),
    beach_rating_min numeric(3,2),
    beach_rating_max numeric(3,2)
);


--
-- Name: COLUMN event_occurrences.duration_sec; Type: COMMENT; Schema: public; Owner: -
--

COMMENT ON COLUMN public.event_occurrences.duration_sec IS 'Продолжительность конкретного повторения в секундах';


--
-- Name: event_occurrences_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.event_occurrences_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: event_occurrences_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.event_occurrences_id_seq OWNED BY public.event_occurrences.id;


--
-- Name: event_private_accesses; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.event_private_accesses (
    id bigint NOT NULL,
    user_id bigint NOT NULL,
    event_id bigint NOT NULL,
    created_at timestamp(0) without time zone DEFAULT CURRENT_TIMESTAMP NOT NULL
);


--
-- Name: event_private_accesses_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.event_private_accesses_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: event_private_accesses_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.event_private_accesses_id_seq OWNED BY public.event_private_accesses.id;


--
-- Name: event_registration_group_invites; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.event_registration_group_invites (
    id bigint NOT NULL,
    event_id bigint NOT NULL,
    group_key character varying(64) NOT NULL,
    from_user_id bigint NOT NULL,
    to_user_id bigint NOT NULL,
    status character varying(24) DEFAULT 'pending'::character varying NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    auto_join_after_registration boolean DEFAULT false NOT NULL
);


--
-- Name: event_registration_group_invites_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.event_registration_group_invites_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: event_registration_group_invites_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.event_registration_group_invites_id_seq OWNED BY public.event_registration_group_invites.id;


--
-- Name: event_registration_logs; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.event_registration_logs (
    id bigint NOT NULL,
    registration_id bigint,
    event_id bigint NOT NULL,
    occurrence_id bigint,
    user_id bigint NOT NULL,
    actor_id bigint,
    action character varying(255) NOT NULL,
    created_at timestamp(0) without time zone NOT NULL,
    meta jsonb
);


--
-- Name: event_registration_logs_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.event_registration_logs_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: event_registration_logs_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.event_registration_logs_id_seq OWNED BY public.event_registration_logs.id;


--
-- Name: event_registrations; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.event_registrations (
    id bigint NOT NULL,
    event_id bigint NOT NULL,
    user_id bigint NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    "position" character varying(32),
    status character varying(24) DEFAULT 'confirmed'::character varying NOT NULL,
    is_cancelled boolean DEFAULT false NOT NULL,
    cancelled_at timestamp(0) without time zone,
    occurrence_id bigint,
    group_key character varying(64),
    payment_status character varying(20),
    payment_id bigint,
    payment_expires_at timestamp(0) without time zone,
    subscription_id bigint,
    subscription_usage_id bigint,
    coupon_id bigint,
    coupon_discount_pct smallint,
    confirmed_at timestamp(0) without time zone,
    auto_booked boolean DEFAULT false NOT NULL,
    organizer_note text,
    premium_auto_booking_id bigint,
    premium_auto_confirm_deadline_at timestamp(0) without time zone
);


--
-- Name: event_registrations_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.event_registrations_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: event_registrations_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.event_registrations_id_seq OWNED BY public.event_registrations.id;


--
-- Name: event_role_slots; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.event_role_slots (
    id bigint NOT NULL,
    event_id bigint NOT NULL,
    role character varying(50) NOT NULL,
    max_slots integer NOT NULL,
    taken_slots integer DEFAULT 0 NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: event_role_slots_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.event_role_slots_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: event_role_slots_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.event_role_slots_id_seq OWNED BY public.event_role_slots.id;


--
-- Name: event_team_applications; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.event_team_applications (
    id bigint NOT NULL,
    event_id bigint NOT NULL,
    event_team_id bigint NOT NULL,
    status character varying(32) DEFAULT 'pending'::character varying NOT NULL,
    submitted_by_user_id bigint,
    applied_at timestamp(0) without time zone,
    reviewed_by_user_id bigint,
    reviewed_at timestamp(0) without time zone,
    rejection_reason text,
    decision_comment text,
    meta json,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: event_team_applications_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.event_team_applications_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: event_team_applications_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.event_team_applications_id_seq OWNED BY public.event_team_applications.id;


--
-- Name: event_team_invites; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.event_team_invites (
    id bigint NOT NULL,
    event_id bigint NOT NULL,
    event_team_id bigint NOT NULL,
    invited_user_id bigint NOT NULL,
    invited_by_user_id bigint,
    team_role character varying(32) DEFAULT 'player'::character varying NOT NULL,
    position_code character varying(32),
    token character varying(120) NOT NULL,
    status character varying(32) DEFAULT 'pending'::character varying NOT NULL,
    expires_at timestamp(0) without time zone,
    accepted_at timestamp(0) without time zone,
    declined_at timestamp(0) without time zone,
    revoked_at timestamp(0) without time zone,
    meta json,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: event_team_invites_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.event_team_invites_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: event_team_invites_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.event_team_invites_id_seq OWNED BY public.event_team_invites.id;


--
-- Name: event_team_member_audits; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.event_team_member_audits (
    id bigint NOT NULL,
    event_team_id bigint NOT NULL,
    user_id bigint,
    action character varying(32) NOT NULL,
    performed_by_user_id bigint,
    old_value json,
    new_value json,
    meta json,
    created_at timestamp(0) without time zone
);


--
-- Name: event_team_member_audits_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.event_team_member_audits_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: event_team_member_audits_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.event_team_member_audits_id_seq OWNED BY public.event_team_member_audits.id;


--
-- Name: event_team_members; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.event_team_members (
    id bigint NOT NULL,
    event_team_id bigint NOT NULL,
    user_id bigint NOT NULL,
    role_code character varying(32) DEFAULT 'player'::character varying NOT NULL,
    confirmation_status character varying(32) DEFAULT 'invited'::character varying NOT NULL,
    position_order smallint,
    invited_by_user_id bigint,
    joined_at timestamp(0) without time zone,
    responded_at timestamp(0) without time zone,
    confirmed_at timestamp(0) without time zone,
    meta json,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    team_role character varying(32),
    position_code character varying(32),
    payment_status character varying(255),
    payment_id bigint
);


--
-- Name: event_team_members_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.event_team_members_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: event_team_members_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.event_team_members_id_seq OWNED BY public.event_team_members.id;


--
-- Name: event_teams; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.event_teams (
    id bigint NOT NULL,
    event_id bigint NOT NULL,
    occurrence_id bigint,
    captain_user_id bigint NOT NULL,
    name character varying(255) NOT NULL,
    team_kind character varying(32) NOT NULL,
    status character varying(32) DEFAULT 'draft'::character varying NOT NULL,
    invite_code character varying(64) NOT NULL,
    is_complete boolean DEFAULT false NOT NULL,
    last_checked_at timestamp(0) without time zone,
    confirmed_at timestamp(0) without time zone,
    meta json,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    payment_status character varying(255),
    payment_id bigint,
    reserve_position smallint,
    confirmation_token character varying(64),
    confirmation_expires_at timestamp(0) without time zone
);


--
-- Name: event_teams_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.event_teams_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: event_teams_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.event_teams_id_seq OWNED BY public.event_teams.id;


--
-- Name: event_templates; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.event_templates (
    id bigint NOT NULL,
    owner_user_id bigint NOT NULL,
    organizer_id bigint,
    name character varying(255) NOT NULL,
    payload json NOT NULL,
    visibility character varying(20) DEFAULT 'private'::character varying NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    user_id bigint
);


--
-- Name: event_templates_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.event_templates_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: event_templates_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.event_templates_id_seq OWNED BY public.event_templates.id;


--
-- Name: event_tournament_settings; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.event_tournament_settings (
    id bigint NOT NULL,
    event_id bigint NOT NULL,
    registration_mode character varying(32) DEFAULT 'individual'::character varying NOT NULL,
    team_size_min smallint,
    team_size_max smallint,
    require_libero boolean DEFAULT false NOT NULL,
    max_rating_sum numeric(4,2),
    allow_reserves boolean DEFAULT false NOT NULL,
    captain_confirms_members boolean DEFAULT true NOT NULL,
    auto_submit_when_ready boolean DEFAULT false NOT NULL,
    seeding_mode character varying(32),
    meta json,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    game_scheme character varying(32),
    reserve_players_max smallint,
    total_players_max smallint,
    teams_count smallint DEFAULT '4'::smallint NOT NULL,
    payment_mode character varying(255) DEFAULT 'free'::character varying NOT NULL,
    allow_incomplete_application boolean DEFAULT false NOT NULL,
    track_lineup boolean DEFAULT false NOT NULL,
    min_teams smallint,
    min_players smallint,
    max_rating_sum_levels integer
);


--
-- Name: event_tournament_settings_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.event_tournament_settings_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: event_tournament_settings_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.event_tournament_settings_id_seq OWNED BY public.event_tournament_settings.id;


--
-- Name: event_trainer_rates; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.event_trainer_rates (
    id bigint NOT NULL,
    event_id bigint NOT NULL,
    user_id bigint NOT NULL,
    rate_type character varying(20) NOT NULL,
    rate numeric(10,2) NOT NULL,
    effective_from timestamp(0) with time zone NOT NULL,
    created_by_user_id bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    CONSTRAINT event_trainer_rates_type_check CHECK (((rate_type)::text = ANY ((ARRAY['hourly'::character varying, 'per_session'::character varying, 'fixed_monthly'::character varying])::text[])))
);


--
-- Name: event_trainer_rates_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.event_trainer_rates_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: event_trainer_rates_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.event_trainer_rates_id_seq OWNED BY public.event_trainer_rates.id;


--
-- Name: event_trainers; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.event_trainers (
    id bigint NOT NULL,
    event_id bigint NOT NULL,
    user_id bigint NOT NULL,
    created_at timestamp without time zone,
    updated_at timestamp without time zone
);


--
-- Name: event_trainers_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.event_trainers_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: event_trainers_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.event_trainers_id_seq OWNED BY public.event_trainers.id;


--
-- Name: events; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.events (
    id bigint NOT NULL,
    title character varying(255) NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    requires_personal_data boolean DEFAULT false NOT NULL,
    classic_level_min smallint,
    beach_level_min smallint,
    organizer_id bigint,
    starts_at timestamp with time zone,
    location_id bigint,
    timezone character varying(255) DEFAULT 'UTC'::character varying NOT NULL,
    visibility character varying(20) DEFAULT 'public'::character varying NOT NULL,
    public_token uuid,
    is_recurring boolean DEFAULT false NOT NULL,
    is_paid boolean DEFAULT false NOT NULL,
    price_text character varying(255),
    is_private boolean DEFAULT false NOT NULL,
    direction character varying(16) DEFAULT 'classic'::character varying NOT NULL,
    format character varying(32) DEFAULT 'game'::character varying NOT NULL,
    allow_registration boolean DEFAULT true NOT NULL,
    recurrence_rule text,
    classic_level_max smallint,
    beach_level_max smallint,
    trainer_user_id bigint,
    registration_starts_at timestamp(0) with time zone,
    registration_ends_at timestamp(0) with time zone,
    cancel_self_until timestamp(0) with time zone,
    age_policy character varying(16) DEFAULT 'any'::character varying NOT NULL,
    is_snow boolean DEFAULT false NOT NULL,
    remind_registration_enabled boolean DEFAULT true NOT NULL,
    remind_registration_minutes_before integer DEFAULT 600 NOT NULL,
    show_participants boolean DEFAULT true NOT NULL,
    description_html text,
    duration_sec integer,
    registration_mode character varying(32) DEFAULT 'single'::character varying NOT NULL,
    tournament_teams_count integer DEFAULT 4 NOT NULL,
    price_minor bigint,
    price_currency character(3),
    child_age_min smallint,
    child_age_max smallint,
    bot_assistant_enabled boolean DEFAULT false NOT NULL,
    bot_assistant_threshold smallint DEFAULT '10'::smallint NOT NULL,
    bot_assistant_max_fill_pct smallint DEFAULT '40'::smallint NOT NULL,
    event_photos json,
    payment_method character varying(20),
    payment_link character varying(255),
    refund_hours_full smallint,
    refund_hours_partial smallint,
    refund_partial_pct smallint,
    ad_yookassa_payment_id character varying(64),
    ad_yookassa_payment_url character varying(512),
    ad_payment_status character varying(255),
    ad_payment_expires_at timestamp(0) without time zone,
    ad_price_rub integer,
    ad_organizer_notified boolean DEFAULT false NOT NULL,
    tournament_mvp_user_id bigint,
    season_id bigint,
    cancel_self_until_waitlist timestamp(0) without time zone,
    timeline_color character varying(7),
    court_booking_id bigint,
    city_notified_at timestamp(0) without time zone,
    tournament_completed_notified_at timestamp(0) without time zone,
    cash_payment_tracking_enabled boolean DEFAULT false NOT NULL,
    brand_id bigint,
    is_outdoor boolean,
    collect_stats boolean DEFAULT false NOT NULL,
    stats_rated boolean DEFAULT false NOT NULL,
    subscription_registration_starts_at timestamp(0) with time zone,
    ad_payment_method character varying(20),
    notify_unrated_players boolean DEFAULT false NOT NULL,
    classic_rating_min numeric(3,2),
    classic_rating_max numeric(3,2),
    beach_rating_min numeric(3,2),
    beach_rating_max numeric(3,2),
    minors_policy character varying(16) DEFAULT 'approval'::character varying NOT NULL
);


--
-- Name: COLUMN events.duration_sec; Type: COMMENT; Schema: public; Owner: -
--

COMMENT ON COLUMN public.events.duration_sec IS 'Продолжительность события в секундах';


--
-- Name: events_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.events_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: events_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.events_id_seq OWNED BY public.events.id;


--
-- Name: failed_jobs; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.failed_jobs (
    id bigint NOT NULL,
    uuid character varying(255) NOT NULL,
    connection text NOT NULL,
    queue text NOT NULL,
    payload text NOT NULL,
    exception text NOT NULL,
    failed_at timestamp(0) without time zone DEFAULT CURRENT_TIMESTAMP NOT NULL
);


--
-- Name: failed_jobs_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.failed_jobs_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: failed_jobs_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.failed_jobs_id_seq OWNED BY public.failed_jobs.id;


--
-- Name: friendships; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.friendships (
    id bigint NOT NULL,
    user_id bigint NOT NULL,
    friend_id bigint NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: friendships_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.friendships_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: friendships_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.friendships_id_seq OWNED BY public.friendships.id;


--
-- Name: job_batches; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.job_batches (
    id character varying(255) NOT NULL,
    name character varying(255) NOT NULL,
    total_jobs integer NOT NULL,
    pending_jobs integer NOT NULL,
    failed_jobs integer NOT NULL,
    failed_job_ids text NOT NULL,
    options text,
    cancelled_at integer,
    created_at integer NOT NULL,
    finished_at integer
);


--
-- Name: jobs; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.jobs (
    id bigint NOT NULL,
    queue character varying(255) NOT NULL,
    payload text NOT NULL,
    attempts smallint NOT NULL,
    reserved_at integer,
    available_at integer NOT NULL,
    created_at integer NOT NULL
);


--
-- Name: jobs_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.jobs_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: jobs_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.jobs_id_seq OWNED BY public.jobs.id;


--
-- Name: king_beach_standings; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.king_beach_standings (
    id bigint NOT NULL,
    stage_id bigint NOT NULL,
    group_id bigint NOT NULL,
    user_id bigint NOT NULL,
    total_points integer DEFAULT 0 NOT NULL,
    rank smallint DEFAULT '0'::smallint NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: king_beach_standings_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.king_beach_standings_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: king_beach_standings_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.king_beach_standings_id_seq OWNED BY public.king_beach_standings.id;


--
-- Name: king_of_court_events; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.king_of_court_events (
    id bigint NOT NULL,
    stage_id bigint NOT NULL,
    round_number smallint NOT NULL,
    event_type character varying(20) NOT NULL,
    team_id bigint,
    king_team_id bigint,
    challenger_team_id bigint,
    queue json NOT NULL,
    round_points json NOT NULL,
    created_by_user_id bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: COLUMN king_of_court_events.event_type; Type: COMMENT; Schema: public; Owner: -
--

COMMENT ON COLUMN public.king_of_court_events.event_type IS 'round_start|king_point|fault|takeover';


--
-- Name: COLUMN king_of_court_events.queue; Type: COMMENT; Schema: public; Owner: -
--

COMMENT ON COLUMN public.king_of_court_events.queue IS 'снимок очереди команд ПОСЛЕ этого события';


--
-- Name: COLUMN king_of_court_events.round_points; Type: COMMENT; Schema: public; Owner: -
--

COMMENT ON COLUMN public.king_of_court_events.round_points IS 'снимок очков текущего раунда {team_id: points} ПОСЛЕ этого события';


--
-- Name: king_of_court_events_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.king_of_court_events_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: king_of_court_events_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.king_of_court_events_id_seq OWNED BY public.king_of_court_events.id;


--
-- Name: leagues; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.leagues (
    id bigint NOT NULL,
    organizer_id bigint NOT NULL,
    name character varying(255) NOT NULL,
    slug character varying(255) NOT NULL,
    direction character varying(255) DEFAULT 'beach'::character varying NOT NULL,
    description text,
    status character varying(255) DEFAULT 'active'::character varying NOT NULL,
    config jsonb,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    vk character varying(255),
    telegram character varying(255),
    max_messenger character varying(255),
    website character varying(255),
    phone character varying(255),
    feeder_league_id bigint
);


--
-- Name: leagues_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.leagues_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: leagues_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.leagues_id_seq OWNED BY public.leagues.id;


--
-- Name: level_scale_changes; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.level_scale_changes (
    id bigint NOT NULL,
    scale_id bigint NOT NULL,
    user_id bigint,
    before jsonb,
    after jsonb,
    created_at timestamp(0) without time zone DEFAULT CURRENT_TIMESTAMP NOT NULL
);


--
-- Name: level_scale_changes_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.level_scale_changes_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: level_scale_changes_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.level_scale_changes_id_seq OWNED BY public.level_scale_changes.id;


--
-- Name: level_scale_items; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.level_scale_items (
    id bigint NOT NULL,
    scale_id bigint NOT NULL,
    "position" smallint NOT NULL,
    rating_from numeric(3,2) NOT NULL,
    name_ru character varying(60) NOT NULL,
    name_en character varying(60),
    short_ru character varying(20),
    short_en character varying(20),
    color character varying(7),
    text_color character varying(7),
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: level_scale_items_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.level_scale_items_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: level_scale_items_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.level_scale_items_id_seq OWNED BY public.level_scale_items.id;


--
-- Name: level_scale_regions; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.level_scale_regions (
    id bigint NOT NULL,
    scale_key character varying(40) NOT NULL,
    country_code character varying(2),
    region_name character varying(120),
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: level_scale_regions_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.level_scale_regions_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: level_scale_regions_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.level_scale_regions_id_seq OWNED BY public.level_scale_regions.id;


--
-- Name: level_scales; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.level_scales (
    id bigint NOT NULL,
    owner_type character varying(16) NOT NULL,
    owner_id bigint,
    owner_key character varying(32) DEFAULT ''::character varying NOT NULL,
    name character varying(120) NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: level_scales_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.level_scales_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: level_scales_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.level_scales_id_seq OWNED BY public.level_scales.id;


--
-- Name: level_schemes; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.level_schemes (
    id bigint NOT NULL,
    owner_type character varying(16) NOT NULL,
    owner_id bigint NOT NULL,
    level smallint NOT NULL,
    name_ru character varying(60) NOT NULL,
    name_en character varying(60),
    short_ru character varying(20),
    short_en character varying(20),
    color character varying(7),
    text_color character varying(7),
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: level_schemes_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.level_schemes_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: level_schemes_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.level_schemes_id_seq OWNED BY public.level_schemes.id;


--
-- Name: level_test_results; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.level_test_results (
    id bigint NOT NULL,
    source character varying(16) NOT NULL,
    nickname character varying(120),
    discipline character varying(16) NOT NULL,
    lang character varying(2) DEFAULT 'ru'::character varying NOT NULL,
    score smallint NOT NULL,
    level character varying(32) NOT NULL,
    capped boolean DEFAULT false NOT NULL,
    created_at timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL
);


--
-- Name: level_test_results_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.level_test_results_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: level_test_results_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.level_test_results_id_seq OWNED BY public.level_test_results.id;


--
-- Name: location_courts; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.location_courts (
    id bigint NOT NULL,
    direction_id bigint NOT NULL,
    name character varying(100) NOT NULL,
    sort_order smallint DEFAULT '0'::smallint NOT NULL,
    is_active boolean DEFAULT true NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    is_indoor boolean DEFAULT false NOT NULL
);


--
-- Name: location_courts_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.location_courts_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: location_courts_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.location_courts_id_seq OWNED BY public.location_courts.id;


--
-- Name: location_directions; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.location_directions (
    id bigint NOT NULL,
    location_id bigint NOT NULL,
    direction character varying(20) NOT NULL,
    courts_count smallint DEFAULT '1'::smallint NOT NULL,
    is_active boolean DEFAULT true NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: location_directions_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.location_directions_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: location_directions_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.location_directions_id_seq OWNED BY public.location_directions.id;


--
-- Name: location_working_hours; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.location_working_hours (
    id bigint NOT NULL,
    direction_id bigint NOT NULL,
    day_of_week smallint NOT NULL,
    opens_at time(0) without time zone,
    closes_at time(0) without time zone,
    is_day_off boolean DEFAULT false NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: location_working_hours_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.location_working_hours_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: location_working_hours_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.location_working_hours_id_seq OWNED BY public.location_working_hours.id;


--
-- Name: locations; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.locations (
    id bigint NOT NULL,
    organizer_id bigint,
    name character varying(255) NOT NULL,
    address character varying(255),
    note text,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    short_text character varying(255),
    long_text text,
    lat numeric(10,7),
    lng numeric(10,7),
    city_id bigint,
    long_text_full text,
    owner_id bigint,
    booking_cancel_hours smallint DEFAULT '24'::smallint NOT NULL,
    refund_policy character varying(20) DEFAULT 'full'::character varying NOT NULL,
    refund_deadline_hours smallint DEFAULT '24'::smallint NOT NULL,
    created_by_user_id bigint
);


--
-- Name: locations_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.locations_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: locations_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.locations_id_seq OWNED BY public.locations.id;


--
-- Name: match_action_log; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.match_action_log (
    id bigint NOT NULL,
    match_id bigint NOT NULL,
    set_number smallint,
    action character varying(30) NOT NULL,
    payload json,
    recorded_by_user_id bigint,
    recorded_by_link_id bigint,
    recorded_by_name character varying(255),
    created_at timestamp(0) without time zone DEFAULT CURRENT_TIMESTAMP NOT NULL
);


--
-- Name: match_action_log_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.match_action_log_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: match_action_log_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.match_action_log_id_seq OWNED BY public.match_action_log.id;


--
-- Name: match_lineup_events; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.match_lineup_events (
    id bigint NOT NULL,
    match_id bigint NOT NULL,
    set_number smallint NOT NULL,
    team_id bigint NOT NULL,
    type character varying(20) NOT NULL,
    out_user_id bigint,
    in_user_id bigint,
    "position" character varying(20),
    zone smallint,
    seq integer NOT NULL,
    score_home smallint DEFAULT '0'::smallint NOT NULL,
    score_away smallint DEFAULT '0'::smallint NOT NULL,
    recorded_by_user_id bigint,
    recorded_by_link_id bigint,
    recorded_by_name character varying(255),
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    client_request_id uuid
);


--
-- Name: match_lineup_events_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.match_lineup_events_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: match_lineup_events_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.match_lineup_events_id_seq OWNED BY public.match_lineup_events.id;


--
-- Name: match_player_stats; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.match_player_stats (
    id bigint NOT NULL,
    match_id bigint NOT NULL,
    set_number smallint DEFAULT '0'::smallint NOT NULL,
    user_id bigint NOT NULL,
    team_id bigint NOT NULL,
    serves_total smallint DEFAULT '0'::smallint NOT NULL,
    aces smallint DEFAULT '0'::smallint NOT NULL,
    serve_errors smallint DEFAULT '0'::smallint NOT NULL,
    attacks_total smallint DEFAULT '0'::smallint NOT NULL,
    kills smallint DEFAULT '0'::smallint NOT NULL,
    attack_errors smallint DEFAULT '0'::smallint NOT NULL,
    blocks smallint DEFAULT '0'::smallint NOT NULL,
    block_errors smallint DEFAULT '0'::smallint NOT NULL,
    digs smallint DEFAULT '0'::smallint NOT NULL,
    reception_errors smallint DEFAULT '0'::smallint NOT NULL,
    assists smallint DEFAULT '0'::smallint NOT NULL,
    points_scored smallint DEFAULT '0'::smallint NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    positions json,
    played boolean
);


--
-- Name: COLUMN match_player_stats.set_number; Type: COMMENT; Schema: public; Owner: -
--

COMMENT ON COLUMN public.match_player_stats.set_number IS '0 = весь матч, 1-5 = конкретный сет';


--
-- Name: match_player_stats_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.match_player_stats_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: match_player_stats_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.match_player_stats_id_seq OWNED BY public.match_player_stats.id;


--
-- Name: match_rally_events; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.match_rally_events (
    id bigint NOT NULL,
    match_id bigint NOT NULL,
    set_number smallint NOT NULL,
    team_id bigint NOT NULL,
    team_point_number smallint NOT NULL,
    action_type character varying(20) NOT NULL,
    player_id bigint,
    stat_team_id bigint,
    dig_user_id bigint,
    assist_user_id bigint,
    recorded_by_user_id bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    seq integer NOT NULL,
    recorded_by_name character varying(255),
    recorded_by_link_id bigint,
    client_request_id uuid,
    attack_type character varying(10)
);


--
-- Name: COLUMN match_rally_events.set_number; Type: COMMENT; Schema: public; Owner: -
--

COMMENT ON COLUMN public.match_rally_events.set_number IS '1-5, агрегат за весь матч считается на лету';


--
-- Name: COLUMN match_rally_events.team_point_number; Type: COMMENT; Schema: public; Owner: -
--

COMMENT ON COLUMN public.match_rally_events.team_point_number IS 'счёт team_id в этом сете после этого очка';


--
-- Name: match_rally_events_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.match_rally_events_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: match_rally_events_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.match_rally_events_id_seq OWNED BY public.match_rally_events.id;


--
-- Name: match_serve_firsts; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.match_serve_firsts (
    id bigint NOT NULL,
    match_id bigint NOT NULL,
    set_number smallint NOT NULL,
    team_id bigint NOT NULL,
    first_server_user_id bigint NOT NULL,
    client_request_id uuid,
    recorded_by_user_id bigint,
    recorded_by_link_id bigint,
    recorded_by_name character varying(255),
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: match_serve_firsts_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.match_serve_firsts_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: match_serve_firsts_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.match_serve_firsts_id_seq OWNED BY public.match_serve_firsts.id;


--
-- Name: match_serve_marks; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.match_serve_marks (
    id bigint NOT NULL,
    match_id bigint NOT NULL,
    set_number smallint NOT NULL,
    team_id bigint NOT NULL,
    client_request_id uuid,
    recorded_by_user_id bigint,
    recorded_by_link_id bigint,
    recorded_by_name character varying(255),
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: match_serve_marks_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.match_serve_marks_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: match_serve_marks_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.match_serve_marks_id_seq OWNED BY public.match_serve_marks.id;


--
-- Name: match_set_lineups; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.match_set_lineups (
    id bigint NOT NULL,
    match_id bigint NOT NULL,
    set_number smallint NOT NULL,
    team_id bigint NOT NULL,
    user_id bigint NOT NULL,
    "position" character varying(20) NOT NULL,
    zone smallint,
    recorded_by_user_id bigint,
    recorded_by_link_id bigint,
    recorded_by_name character varying(255),
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: match_set_lineups_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.match_set_lineups_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: match_set_lineups_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.match_set_lineups_id_seq OWNED BY public.match_set_lineups.id;


--
-- Name: match_set_starts; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.match_set_starts (
    id bigint NOT NULL,
    match_id bigint NOT NULL,
    set_number smallint NOT NULL,
    first_serve_team_id bigint,
    recorded_by_user_id bigint,
    recorded_by_link_id bigint,
    recorded_by_name character varying(255),
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: match_set_starts_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.match_set_starts_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: match_set_starts_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.match_set_starts_id_seq OWNED BY public.match_set_starts.id;


--
-- Name: max_bindings; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.max_bindings (
    id bigint NOT NULL,
    user_id bigint NOT NULL,
    token character varying(128) NOT NULL,
    expires_at timestamp(0) without time zone NOT NULL,
    used_at timestamp(0) without time zone,
    max_chat_id character varying(255),
    meta json,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    created_by_admin_id bigint
);


--
-- Name: max_bindings_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.max_bindings_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: max_bindings_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.max_bindings_id_seq OWNED BY public.max_bindings.id;


--
-- Name: max_login_attempts; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.max_login_attempts (
    id bigint NOT NULL,
    public_id character varying(40) NOT NULL,
    secret_hash character(64) NOT NULL,
    code character(4) NOT NULL,
    status character varying(16) DEFAULT 'pending'::character varying NOT NULL,
    intent character varying(8) DEFAULT 'login'::character varying NOT NULL,
    user_id bigint,
    max_user_id character varying(64),
    max_chat_id character varying(64),
    max_name character varying(191),
    max_username character varying(191),
    attempts smallint DEFAULT '0'::smallint NOT NULL,
    return_to text,
    ip character varying(64),
    user_agent character varying(255),
    expires_at timestamp(0) with time zone NOT NULL,
    approved_at timestamp(0) with time zone,
    created_at timestamp(0) with time zone,
    updated_at timestamp(0) with time zone
);


--
-- Name: max_login_attempts_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.max_login_attempts_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: max_login_attempts_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.max_login_attempts_id_seq OWNED BY public.max_login_attempts.id;


--
-- Name: media; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.media (
    id bigint NOT NULL,
    model_type character varying(255) NOT NULL,
    model_id bigint NOT NULL,
    uuid uuid,
    collection_name character varying(255) NOT NULL,
    name character varying(255) NOT NULL,
    file_name character varying(255) NOT NULL,
    mime_type character varying(255),
    disk character varying(255) NOT NULL,
    conversions_disk character varying(255),
    size bigint NOT NULL,
    manipulations json NOT NULL,
    custom_properties json NOT NULL,
    generated_conversions json NOT NULL,
    responsive_images json NOT NULL,
    order_column integer,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: media_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.media_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: media_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.media_id_seq OWNED BY public.media.id;


--
-- Name: migrations; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.migrations (
    id integer NOT NULL,
    migration character varying(255) NOT NULL,
    batch integer NOT NULL
);


--
-- Name: migrations_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.migrations_id_seq
    AS integer
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: migrations_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.migrations_id_seq OWNED BY public.migrations.id;


--
-- Name: notification_deliveries; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.notification_deliveries (
    id bigint NOT NULL,
    event_id bigint,
    occurrence_id bigint,
    user_id bigint,
    type character varying(255) NOT NULL,
    channel character varying(255) NOT NULL,
    status character varying(255) DEFAULT 'queued'::character varying NOT NULL,
    scheduled_at timestamp(0) with time zone,
    sent_at timestamp(0) with time zone,
    dedupe_key character varying(255) NOT NULL,
    payload json,
    error text,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    attempts smallint DEFAULT '0'::smallint NOT NULL,
    next_retry_at timestamp(0) with time zone,
    is_retryable boolean
);


--
-- Name: notification_deliveries_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.notification_deliveries_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: notification_deliveries_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.notification_deliveries_id_seq OWNED BY public.notification_deliveries.id;


--
-- Name: notification_templates; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.notification_templates (
    id bigint NOT NULL,
    code character varying(100) NOT NULL,
    name character varying(255) NOT NULL,
    channel character varying(32),
    title_template character varying(500),
    body_template text,
    image_url character varying(2048),
    button_text character varying(255),
    button_url_template character varying(2048),
    is_active boolean DEFAULT true NOT NULL,
    meta json,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: notification_templates_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.notification_templates_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: notification_templates_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.notification_templates_id_seq OWNED BY public.notification_templates.id;


--
-- Name: notifications; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.notifications (
    id uuid NOT NULL,
    type character varying(255) NOT NULL,
    notifiable_type character varying(255) NOT NULL,
    notifiable_id bigint NOT NULL,
    data text NOT NULL,
    read_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: occurrence_waitlist; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.occurrence_waitlist (
    id bigint NOT NULL,
    occurrence_id bigint NOT NULL,
    user_id bigint NOT NULL,
    positions json DEFAULT '[]'::json NOT NULL,
    notified_at timestamp(0) without time zone,
    notification_expires_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    sort_order integer DEFAULT 0 NOT NULL
);


--
-- Name: occurrence_waitlist_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.occurrence_waitlist_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: occurrence_waitlist_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.occurrence_waitlist_id_seq OWNED BY public.occurrence_waitlist.id;


--
-- Name: organizer_minor_approvals; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.organizer_minor_approvals (
    id bigint NOT NULL,
    organizer_id bigint NOT NULL,
    user_id bigint NOT NULL,
    status character varying(16) DEFAULT 'pending'::character varying NOT NULL,
    requested_event_id bigint,
    requested_direction character varying(8),
    decided_by bigint,
    decided_at timestamp(0) without time zone,
    last_notified_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: organizer_minor_approvals_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.organizer_minor_approvals_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: organizer_minor_approvals_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.organizer_minor_approvals_id_seq OWNED BY public.organizer_minor_approvals.id;


--
-- Name: organizer_minor_level_asks; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.organizer_minor_level_asks (
    id bigint NOT NULL,
    organizer_id bigint NOT NULL,
    user_id bigint NOT NULL,
    direction character varying(8) NOT NULL,
    event_id bigint,
    last_asked_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: organizer_minor_level_asks_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.organizer_minor_level_asks_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: organizer_minor_level_asks_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.organizer_minor_level_asks_id_seq OWNED BY public.organizer_minor_level_asks.id;


--
-- Name: organizer_requests; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.organizer_requests (
    id bigint NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    user_id bigint NOT NULL,
    status character varying(255) DEFAULT 'pending'::character varying NOT NULL,
    message text,
    reviewed_by bigint,
    reviewed_at timestamp(0) without time zone
);


--
-- Name: organizer_requests_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.organizer_requests_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: organizer_requests_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.organizer_requests_id_seq OWNED BY public.organizer_requests.id;


--
-- Name: organizer_staff; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.organizer_staff (
    id bigint NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    organizer_id bigint NOT NULL,
    staff_user_id bigint NOT NULL,
    can_manage_subs boolean DEFAULT false NOT NULL
);


--
-- Name: organizer_staff_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.organizer_staff_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: organizer_staff_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.organizer_staff_id_seq OWNED BY public.organizer_staff.id;


--
-- Name: organizer_subscriptions; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.organizer_subscriptions (
    id bigint NOT NULL,
    user_id bigint NOT NULL,
    plan character varying(255) NOT NULL,
    status character varying(255) DEFAULT 'active'::character varying NOT NULL,
    starts_at timestamp(0) without time zone NOT NULL,
    expires_at timestamp(0) without time zone NOT NULL,
    payment_method character varying(255),
    payment_id character varying(255),
    amount_rub numeric(10,2),
    auto_renew boolean DEFAULT false NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    expiry_notice_days smallint
);


--
-- Name: organizer_subscriptions_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.organizer_subscriptions_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: organizer_subscriptions_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.organizer_subscriptions_id_seq OWNED BY public.organizer_subscriptions.id;


--
-- Name: organizer_widgets; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.organizer_widgets (
    id bigint NOT NULL,
    user_id bigint NOT NULL,
    api_key character varying(64) NOT NULL,
    allowed_domains json,
    settings json,
    is_active boolean DEFAULT true NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: organizer_widgets_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.organizer_widgets_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: organizer_widgets_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.organizer_widgets_id_seq OWNED BY public.organizer_widgets.id;


--
-- Name: page_view_totals; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.page_view_totals (
    entity_type character varying(64) NOT NULL,
    entity_id bigint NOT NULL,
    views bigint DEFAULT '0'::bigint NOT NULL,
    updated_at timestamp(0) with time zone
);


--
-- Name: page_views; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.page_views (
    id bigint NOT NULL,
    entity_type character varying(50) NOT NULL,
    entity_id bigint NOT NULL,
    user_id bigint,
    ip character varying(45),
    session_id character varying(100),
    is_bot boolean DEFAULT false NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: page_views_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.page_views_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: page_views_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.page_views_id_seq OWNED BY public.page_views.id;


--
-- Name: password_reset_tokens; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.password_reset_tokens (
    email character varying(255) NOT NULL,
    token character varying(255) NOT NULL,
    created_at timestamp(0) without time zone
);


--
-- Name: payment_late_marks; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.payment_late_marks (
    id bigint NOT NULL,
    payment_id bigint NOT NULL,
    user_id bigint NOT NULL,
    organizer_id bigint NOT NULL,
    event_id bigint,
    marked_at timestamp(0) without time zone NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: payment_late_marks_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.payment_late_marks_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: payment_late_marks_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.payment_late_marks_id_seq OWNED BY public.payment_late_marks.id;


--
-- Name: payment_settings; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.payment_settings (
    id bigint NOT NULL,
    organizer_id bigint NOT NULL,
    default_method character varying(20) DEFAULT 'cash'::character varying NOT NULL,
    tbank_link character varying(255),
    sber_link character varying(255),
    yoomoney_shop_id character varying(255),
    yoomoney_secret_key character varying(255),
    yoomoney_enabled boolean DEFAULT false NOT NULL,
    yoomoney_verified boolean DEFAULT false NOT NULL,
    refund_hours_full smallint DEFAULT '48'::smallint NOT NULL,
    refund_hours_partial smallint DEFAULT '24'::smallint NOT NULL,
    refund_partial_pct smallint DEFAULT '50'::smallint NOT NULL,
    refund_no_quorum_full boolean DEFAULT true NOT NULL,
    payment_hold_minutes smallint DEFAULT '15'::smallint NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    ad_event_price_rub integer DEFAULT 0 NOT NULL,
    payment_for_rentals boolean DEFAULT false NOT NULL,
    fee_percent numeric(5,2) DEFAULT '0'::numeric NOT NULL,
    fee_mode character varying(10) DEFAULT 'included'::character varying NOT NULL,
    tax_percent numeric(5,2) DEFAULT '0'::numeric NOT NULL,
    tax_mode character varying(10) DEFAULT 'included'::character varying NOT NULL,
    fee_methods json,
    tax_system character varying(30),
    yookassa_receipt_enabled boolean DEFAULT false NOT NULL,
    yookassa_vat_code smallint DEFAULT '1'::smallint NOT NULL,
    yookassa_tax_system_code smallint,
    offer_choice boolean DEFAULT false NOT NULL,
    offer_methods json
);


--
-- Name: payment_settings_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.payment_settings_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: payment_settings_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.payment_settings_id_seq OWNED BY public.payment_settings.id;


--
-- Name: payments; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.payments (
    id bigint NOT NULL,
    user_id bigint NOT NULL,
    organizer_id bigint,
    event_id bigint,
    occurrence_id bigint,
    registration_id bigint,
    method character varying(20) NOT NULL,
    status character varying(20) DEFAULT 'pending'::character varying NOT NULL,
    amount_minor integer NOT NULL,
    currency character varying(3) DEFAULT 'RUB'::character varying NOT NULL,
    yoomoney_payment_id character varying(255),
    yoomoney_confirmation_url character varying(500),
    yoomoney_meta json,
    expires_at timestamp(0) without time zone,
    user_confirmed boolean DEFAULT false NOT NULL,
    org_confirmed boolean DEFAULT false NOT NULL,
    user_confirmed_at timestamp(0) without time zone,
    org_confirmed_at timestamp(0) without time zone,
    refund_amount_minor integer,
    refund_reason character varying(255),
    refunded_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    team_id bigint,
    team_member_id bigint,
    court_booking_id bigint,
    cash_ban_deadline_at timestamp(0) without time zone,
    cash_banned_at timestamp(0) without time zone,
    fee_minor bigint DEFAULT '0'::bigint NOT NULL,
    tax_minor bigint DEFAULT '0'::bigint NOT NULL
);


--
-- Name: payments_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.payments_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: payments_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.payments_id_seq OWNED BY public.payments.id;


--
-- Name: personal_access_tokens; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.personal_access_tokens (
    id bigint NOT NULL,
    tokenable_type character varying(255) NOT NULL,
    tokenable_id bigint NOT NULL,
    name text NOT NULL,
    token character varying(64) NOT NULL,
    abilities text,
    last_used_at timestamp(0) without time zone,
    expires_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: personal_access_tokens_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.personal_access_tokens_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: personal_access_tokens_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.personal_access_tokens_id_seq OWNED BY public.personal_access_tokens.id;


--
-- Name: platform_payment_settings; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.platform_payment_settings (
    id bigint NOT NULL,
    method character varying(255) DEFAULT 'tbank_link'::character varying NOT NULL,
    tbank_link character varying(255),
    sber_link character varying(255),
    yoomoney_shop_id character varying(255),
    yoomoney_secret_key text,
    yoomoney_verified boolean DEFAULT false NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    ad_event_price_rub integer DEFAULT 0 NOT NULL,
    payment_admin_id bigint DEFAULT '1'::bigint NOT NULL,
    organizer_pro_trial_days integer DEFAULT 7 NOT NULL,
    organizer_pro_month_rub integer DEFAULT 499 NOT NULL,
    organizer_pro_quarter_rub integer DEFAULT 1199 NOT NULL,
    organizer_pro_year_rub integer DEFAULT 3999 NOT NULL,
    organizer_pro_half_rub integer DEFAULT 3490 NOT NULL,
    premium_half_rub integer DEFAULT 2490 NOT NULL,
    premium_year_rub integer DEFAULT 3990 NOT NULL,
    yookassa_receipt_enabled boolean DEFAULT false NOT NULL,
    yookassa_vat_code smallint DEFAULT '1'::smallint NOT NULL,
    yookassa_tax_system_code smallint,
    sub_fee_percent numeric(5,2) DEFAULT '0'::numeric NOT NULL,
    sub_fee_mode character varying(10) DEFAULT 'included'::character varying NOT NULL,
    sub_tax_percent numeric(5,2) DEFAULT '0'::numeric NOT NULL,
    sub_tax_mode character varying(10) DEFAULT 'included'::character varying NOT NULL,
    ad_fee_percent numeric(5,2) DEFAULT '0'::numeric NOT NULL,
    ad_fee_mode character varying(10) DEFAULT 'included'::character varying NOT NULL,
    ad_tax_percent numeric(5,2) DEFAULT '0'::numeric NOT NULL,
    ad_tax_mode character varying(10) DEFAULT 'included'::character varying NOT NULL,
    sub_fee_methods json,
    ad_fee_methods json,
    sub_tax_system character varying(30),
    ad_tax_system character varying(30),
    offer_choice boolean DEFAULT false NOT NULL,
    offer_methods json,
    CONSTRAINT platform_payment_settings_method_check CHECK (((method)::text = ANY (ARRAY[('tbank_link'::character varying)::text, ('sber_link'::character varying)::text, ('yoomoney'::character varying)::text])))
);


--
-- Name: platform_payment_settings_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.platform_payment_settings_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: platform_payment_settings_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.platform_payment_settings_id_seq OWNED BY public.platform_payment_settings.id;


--
-- Name: player_career_stats; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.player_career_stats (
    id bigint NOT NULL,
    user_id bigint NOT NULL,
    direction character varying(255) NOT NULL,
    total_tournaments smallint DEFAULT '0'::smallint NOT NULL,
    total_matches smallint DEFAULT '0'::smallint NOT NULL,
    total_wins smallint DEFAULT '0'::smallint NOT NULL,
    total_sets_won smallint DEFAULT '0'::smallint NOT NULL,
    total_sets_lost smallint DEFAULT '0'::smallint NOT NULL,
    total_points_scored integer DEFAULT 0 NOT NULL,
    total_points_conceded integer DEFAULT 0 NOT NULL,
    match_win_rate numeric(5,2) DEFAULT '0'::numeric NOT NULL,
    set_win_rate numeric(5,2) DEFAULT '0'::numeric NOT NULL,
    best_placement smallint,
    elo_rating smallint DEFAULT '1500'::smallint NOT NULL,
    updated_at timestamp(0) without time zone,
    total_serves integer DEFAULT 0 NOT NULL,
    total_aces integer DEFAULT 0 NOT NULL,
    total_serve_errors integer DEFAULT 0 NOT NULL,
    total_attacks integer DEFAULT 0 NOT NULL,
    total_kills integer DEFAULT 0 NOT NULL,
    total_attack_errors integer DEFAULT 0 NOT NULL,
    total_blocks integer DEFAULT 0 NOT NULL,
    total_block_errors integer DEFAULT 0 NOT NULL,
    total_digs integer DEFAULT 0 NOT NULL,
    total_reception_errors integer DEFAULT 0 NOT NULL,
    total_assists integer DEFAULT 0 NOT NULL,
    total_points_detailed integer DEFAULT 0 NOT NULL,
    serve_efficiency numeric(5,2) DEFAULT '0'::numeric NOT NULL,
    attack_efficiency numeric(5,2) DEFAULT '0'::numeric NOT NULL,
    reception_efficiency numeric(5,2) DEFAULT '0'::numeric NOT NULL,
    mvp_count smallint DEFAULT '0'::smallint NOT NULL,
    mu numeric(6,3) DEFAULT '25'::numeric NOT NULL,
    sigma numeric(6,3) DEFAULT 8.333 NOT NULL,
    mu_peak numeric(6,3) DEFAULT '25'::numeric NOT NULL,
    mu_peak_date date,
    unique_opponents integer DEFAULT 0 NOT NULL,
    unique_partners integer DEFAULT 0 NOT NULL,
    main_partner_id bigint,
    main_partner_games smallint DEFAULT '0'::smallint NOT NULL,
    pair_stability numeric(5,2) DEFAULT '0'::numeric NOT NULL,
    last_5_form character varying(10),
    last_10_form character varying(20),
    points_ratio numeric(5,3) DEFAULT '1'::numeric NOT NULL
);


--
-- Name: player_career_stats_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.player_career_stats_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: player_career_stats_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.player_career_stats_id_seq OWNED BY public.player_career_stats.id;


--
-- Name: player_follows; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.player_follows (
    id bigint NOT NULL,
    follower_user_id bigint NOT NULL,
    followed_user_id bigint NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: player_follows_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.player_follows_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: player_follows_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.player_follows_id_seq OWNED BY public.player_follows.id;


--
-- Name: player_opponent_stats; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.player_opponent_stats (
    id bigint NOT NULL,
    user_id bigint NOT NULL,
    opponent_id bigint NOT NULL,
    matches_against integer DEFAULT 0 NOT NULL,
    wins_against integer DEFAULT 0 NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: player_opponent_stats_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.player_opponent_stats_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: player_opponent_stats_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.player_opponent_stats_id_seq OWNED BY public.player_opponent_stats.id;


--
-- Name: player_pair_stats; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.player_pair_stats (
    id bigint NOT NULL,
    player1_id bigint NOT NULL,
    player2_id bigint NOT NULL,
    matches_together integer DEFAULT 0 NOT NULL,
    wins_together integer DEFAULT 0 NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    direction character varying(20) DEFAULT 'beach'::character varying NOT NULL,
    game_scheme character varying(20)
);


--
-- Name: player_pair_stats_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.player_pair_stats_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: player_pair_stats_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.player_pair_stats_id_seq OWNED BY public.player_pair_stats.id;


--
-- Name: player_rating_adjustments; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.player_rating_adjustments (
    id bigint NOT NULL,
    user_id bigint NOT NULL,
    direction character varying(8) NOT NULL,
    rating_before numeric(3,2),
    rating_after numeric(3,2),
    source character varying(16) NOT NULL,
    action character varying(8) NOT NULL,
    set_by bigint,
    created_at timestamp(0) without time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    reverted_by bigint,
    reverted_at timestamp(0) without time zone,
    revert_of_id bigint,
    meta jsonb
);


--
-- Name: player_rating_adjustments_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.player_rating_adjustments_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: player_rating_adjustments_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.player_rating_adjustments_id_seq OWNED BY public.player_rating_adjustments.id;


--
-- Name: player_rating_anchors; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.player_rating_anchors (
    id bigint NOT NULL,
    user_id bigint NOT NULL,
    direction character varying(8) NOT NULL,
    rating numeric(3,2),
    source character varying(16) NOT NULL,
    effective_from timestamp(0) without time zone NOT NULL,
    set_by bigint,
    created_at timestamp(0) without time zone DEFAULT CURRENT_TIMESTAMP NOT NULL
);


--
-- Name: player_rating_anchors_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.player_rating_anchors_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: player_rating_anchors_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.player_rating_anchors_id_seq OWNED BY public.player_rating_anchors.id;


--
-- Name: player_rating_history; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.player_rating_history (
    id bigint NOT NULL,
    user_id bigint NOT NULL,
    event_id bigint,
    match_id bigint,
    mu_before numeric(6,3) NOT NULL,
    mu_after numeric(6,3) NOT NULL,
    sigma_before numeric(6,3) NOT NULL,
    sigma_after numeric(6,3) NOT NULL,
    mu_delta numeric(6,3) GENERATED ALWAYS AS ((mu_after - mu_before)) STORED NOT NULL,
    sigma_delta numeric(6,3) GENERATED ALWAYS AS ((sigma_after - sigma_before)) STORED NOT NULL,
    recorded_at timestamp(0) without time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    created_at timestamp(0) without time zone
);


--
-- Name: player_rating_history_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.player_rating_history_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: player_rating_history_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.player_rating_history_id_seq OWNED BY public.player_rating_history.id;


--
-- Name: player_rating_recalc; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.player_rating_recalc (
    id bigint NOT NULL,
    user_id bigint NOT NULL,
    direction character varying(8) NOT NULL,
    level_before smallint,
    level_after smallint,
    rating_before numeric(3,2),
    rating_after numeric(3,2),
    games_counted integer DEFAULT 0 NOT NULL,
    sigma numeric(6,3),
    provisional boolean DEFAULT false NOT NULL,
    calculated_at timestamp(0) without time zone DEFAULT CURRENT_TIMESTAMP NOT NULL
);


--
-- Name: player_rating_recalc_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.player_rating_recalc_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: player_rating_recalc_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.player_rating_recalc_id_seq OWNED BY public.player_rating_recalc.id;


--
-- Name: player_rating_recalcs; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.player_rating_recalcs (
    id bigint NOT NULL,
    user_id bigint NOT NULL,
    direction character varying(16) NOT NULL,
    rating_before numeric(4,2) NOT NULL,
    rating_after numeric(4,2) NOT NULL,
    notified boolean DEFAULT false NOT NULL,
    applied_at timestamp(0) without time zone NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    batch character varying(32)
);


--
-- Name: player_rating_recalcs_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.player_rating_recalcs_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: player_rating_recalcs_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.player_rating_recalcs_id_seq OWNED BY public.player_rating_recalcs.id;


--
-- Name: player_rating_snapshots; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.player_rating_snapshots (
    id bigint NOT NULL,
    batch character varying(32) NOT NULL,
    user_id bigint NOT NULL,
    data jsonb NOT NULL,
    created_at timestamp(0) without time zone
);


--
-- Name: player_rating_snapshots_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.player_rating_snapshots_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: player_rating_snapshots_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.player_rating_snapshots_id_seq OWNED BY public.player_rating_snapshots.id;


--
-- Name: player_rating_table_snapshots; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.player_rating_table_snapshots (
    id bigint NOT NULL,
    batch character varying(32) NOT NULL,
    table_name character varying(64) NOT NULL,
    rows jsonb NOT NULL,
    created_at timestamp(0) without time zone
);


--
-- Name: player_rating_table_snapshots_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.player_rating_table_snapshots_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: player_rating_table_snapshots_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.player_rating_table_snapshots_id_seq OWNED BY public.player_rating_table_snapshots.id;


--
-- Name: player_tournament_stats; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.player_tournament_stats (
    id bigint NOT NULL,
    event_id bigint NOT NULL,
    user_id bigint NOT NULL,
    team_id bigint NOT NULL,
    matches_played smallint DEFAULT '0'::smallint NOT NULL,
    matches_won smallint DEFAULT '0'::smallint NOT NULL,
    sets_won smallint DEFAULT '0'::smallint NOT NULL,
    sets_lost smallint DEFAULT '0'::smallint NOT NULL,
    points_scored integer DEFAULT 0 NOT NULL,
    points_conceded integer DEFAULT 0 NOT NULL,
    match_win_rate numeric(5,2) DEFAULT '0'::numeric NOT NULL,
    set_win_rate numeric(5,2) DEFAULT '0'::numeric NOT NULL,
    point_diff integer DEFAULT 0 NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    total_serves integer DEFAULT 0 NOT NULL,
    total_aces integer DEFAULT 0 NOT NULL,
    total_serve_errors integer DEFAULT 0 NOT NULL,
    total_attacks integer DEFAULT 0 NOT NULL,
    total_kills integer DEFAULT 0 NOT NULL,
    total_attack_errors integer DEFAULT 0 NOT NULL,
    total_blocks integer DEFAULT 0 NOT NULL,
    total_block_errors integer DEFAULT 0 NOT NULL,
    total_digs integer DEFAULT 0 NOT NULL,
    total_reception_errors integer DEFAULT 0 NOT NULL,
    total_assists integer DEFAULT 0 NOT NULL,
    total_points_detailed integer DEFAULT 0 NOT NULL,
    serve_efficiency numeric(5,2) DEFAULT '0'::numeric NOT NULL,
    attack_efficiency numeric(5,2) DEFAULT '0'::numeric NOT NULL,
    reception_efficiency numeric(5,2) DEFAULT '0'::numeric NOT NULL,
    mvp_count smallint DEFAULT '0'::smallint NOT NULL,
    occurrence_id bigint
);


--
-- Name: COLUMN player_tournament_stats.total_points_detailed; Type: COMMENT; Schema: public; Owner: -
--

COMMENT ON COLUMN public.player_tournament_stats.total_points_detailed IS 'aces+kills+blocks';


--
-- Name: player_tournament_stats_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.player_tournament_stats_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: player_tournament_stats_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.player_tournament_stats_id_seq OWNED BY public.player_tournament_stats.id;


--
-- Name: premium_auto_bookings; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.premium_auto_bookings (
    id bigint NOT NULL,
    user_id bigint NOT NULL,
    event_id bigint NOT NULL,
    "position" character varying(32) NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: premium_auto_bookings_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.premium_auto_bookings_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: premium_auto_bookings_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.premium_auto_bookings_id_seq OWNED BY public.premium_auto_bookings.id;


--
-- Name: premium_subscriptions; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.premium_subscriptions (
    id bigint NOT NULL,
    user_id bigint NOT NULL,
    plan character varying(255) NOT NULL,
    status character varying(255) DEFAULT 'active'::character varying NOT NULL,
    starts_at timestamp(0) without time zone NOT NULL,
    expires_at timestamp(0) without time zone NOT NULL,
    referred_by bigint,
    payment_id character varying(255),
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    weekly_digest boolean DEFAULT true NOT NULL,
    notify_level_min smallint,
    notify_level_max smallint,
    notify_city_id bigint,
    hide_from_followers boolean DEFAULT false NOT NULL,
    expiry_notice_days smallint,
    notify_classic_rating_min numeric(3,2),
    notify_classic_rating_max numeric(3,2),
    notify_beach_rating_min numeric(3,2),
    notify_beach_rating_max numeric(3,2),
    CONSTRAINT premium_subscriptions_plan_check CHECK (((plan)::text = ANY ((ARRAY['trial'::character varying, 'month'::character varying, 'quarter'::character varying, 'half'::character varying, 'year'::character varying])::text[]))),
    CONSTRAINT premium_subscriptions_status_check CHECK (((status)::text = ANY (ARRAY[('active'::character varying)::text, ('expired'::character varying)::text, ('cancelled'::character varying)::text, ('pending'::character varying)::text])))
);


--
-- Name: premium_subscriptions_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.premium_subscriptions_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: premium_subscriptions_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.premium_subscriptions_id_seq OWNED BY public.premium_subscriptions.id;


--
-- Name: profile_visits; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.profile_visits (
    id bigint NOT NULL,
    profile_user_id bigint NOT NULL,
    visitor_user_id bigint NOT NULL,
    visited_at timestamp(0) without time zone NOT NULL
);


--
-- Name: profile_visits_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.profile_visits_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: profile_visits_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.profile_visits_id_seq OWNED BY public.profile_visits.id;


--
-- Name: promotion_history; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.promotion_history (
    id bigint NOT NULL,
    season_id bigint NOT NULL,
    occurrence_id bigint,
    round_number smallint,
    league_team_id bigint NOT NULL,
    user_id bigint NOT NULL,
    team_id bigint,
    from_division_id bigint,
    to_division_id bigint,
    from_league_id bigint,
    to_league_id bigint,
    action character varying(30) NOT NULL,
    status character varying(20) DEFAULT 'completed'::character varying NOT NULL,
    initiated_by character varying(20) DEFAULT 'system'::character varying NOT NULL,
    notes text,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: promotion_history_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.promotion_history_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: promotion_history_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.promotion_history_id_seq OWNED BY public.promotion_history.id;


--
-- Name: rental_clients; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.rental_clients (
    id bigint NOT NULL,
    owner_id bigint NOT NULL,
    name character varying(150) NOT NULL,
    phone character varying(20) NOT NULL,
    email character varying(190),
    consent_at timestamp(0) without time zone,
    notes text,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: rental_clients_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.rental_clients_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: rental_clients_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.rental_clients_id_seq OWNED BY public.rental_clients.id;


--
-- Name: rental_widgets; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.rental_widgets (
    id bigint NOT NULL,
    user_id bigint NOT NULL,
    api_key character varying(64) NOT NULL,
    allowed_domains json,
    settings json,
    is_active boolean DEFAULT true NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    kind character varying(16) DEFAULT 'cards'::character varying NOT NULL
);


--
-- Name: rental_widgets_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.rental_widgets_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: rental_widgets_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.rental_widgets_id_seq OWNED BY public.rental_widgets.id;


--
-- Name: school_trainer_rates; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.school_trainer_rates (
    id bigint NOT NULL,
    school_id bigint NOT NULL,
    user_id bigint NOT NULL,
    rate_type character varying(20) NOT NULL,
    rate numeric(10,2) NOT NULL,
    effective_from timestamp(0) with time zone NOT NULL,
    created_by_user_id bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    CONSTRAINT school_trainer_rates_type_check CHECK (((rate_type)::text = ANY ((ARRAY['hourly'::character varying, 'per_session'::character varying, 'fixed_monthly'::character varying])::text[])))
);


--
-- Name: school_trainer_rates_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.school_trainer_rates_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: school_trainer_rates_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.school_trainer_rates_id_seq OWNED BY public.school_trainer_rates.id;


--
-- Name: school_trainers; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.school_trainers (
    id bigint NOT NULL,
    school_id bigint NOT NULL,
    user_id bigint NOT NULL,
    invited_by_user_id bigint,
    status character varying(20) DEFAULT 'pending'::character varying NOT NULL,
    can_manage_schedule boolean DEFAULT false NOT NULL,
    can_manage_registrations boolean DEFAULT false NOT NULL,
    can_view_analytics boolean DEFAULT false NOT NULL,
    invited_at timestamp(0) with time zone,
    confirmed_at timestamp(0) with time zone,
    removed_at timestamp(0) with time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    CONSTRAINT school_trainers_status_check CHECK (((status)::text = ANY ((ARRAY['pending'::character varying, 'confirmed'::character varying, 'declined'::character varying, 'removed'::character varying])::text[])))
);


--
-- Name: school_trainers_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.school_trainers_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: school_trainers_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.school_trainers_id_seq OWNED BY public.school_trainers.id;


--
-- Name: sessions; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.sessions (
    id character varying(255) NOT NULL,
    user_id bigint,
    ip_address character varying(45),
    user_agent text,
    payload text NOT NULL,
    last_activity integer NOT NULL
);


--
-- Name: staff_logs; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.staff_logs (
    id bigint NOT NULL,
    staff_user_id bigint NOT NULL,
    organizer_id bigint NOT NULL,
    action character varying(100) NOT NULL,
    entity_type character varying(50),
    entity_id bigint,
    description text,
    meta json,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: staff_logs_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.staff_logs_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: staff_logs_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.staff_logs_id_seq OWNED BY public.staff_logs.id;


--
-- Name: subscription_auto_bookings; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.subscription_auto_bookings (
    id bigint NOT NULL,
    subscription_id bigint NOT NULL,
    user_id bigint NOT NULL,
    event_id bigint NOT NULL,
    "position" character varying(32),
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: subscription_auto_bookings_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.subscription_auto_bookings_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: subscription_auto_bookings_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.subscription_auto_bookings_id_seq OWNED BY public.subscription_auto_bookings.id;


--
-- Name: subscription_coupon_logs; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.subscription_coupon_logs (
    id bigint NOT NULL,
    entity_type character varying(20) NOT NULL,
    entity_id bigint NOT NULL,
    user_id bigint,
    action character varying(30) NOT NULL,
    payload json,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: subscription_coupon_logs_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.subscription_coupon_logs_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: subscription_coupon_logs_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.subscription_coupon_logs_id_seq OWNED BY public.subscription_coupon_logs.id;


--
-- Name: subscription_templates; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.subscription_templates (
    id bigint NOT NULL,
    organizer_id bigint NOT NULL,
    name character varying(150) NOT NULL,
    description text,
    event_ids json,
    valid_from date,
    valid_until date,
    visits_total smallint NOT NULL,
    cancel_hours_before smallint DEFAULT '0'::smallint NOT NULL,
    freeze_enabled boolean DEFAULT false NOT NULL,
    freeze_max_weeks smallint DEFAULT '0'::smallint NOT NULL,
    freeze_max_months smallint DEFAULT '0'::smallint NOT NULL,
    transfer_enabled boolean DEFAULT false NOT NULL,
    auto_booking_enabled boolean DEFAULT false NOT NULL,
    price_minor integer DEFAULT 0 NOT NULL,
    currency character varying(3) DEFAULT 'RUB'::character varying NOT NULL,
    sale_limit integer,
    sold_count integer DEFAULT 0 NOT NULL,
    sale_enabled boolean DEFAULT false NOT NULL,
    is_active boolean DEFAULT true NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    duration_months smallint DEFAULT '0'::smallint NOT NULL,
    duration_days smallint DEFAULT '0'::smallint NOT NULL
);


--
-- Name: subscription_templates_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.subscription_templates_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: subscription_templates_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.subscription_templates_id_seq OWNED BY public.subscription_templates.id;


--
-- Name: subscription_usages; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.subscription_usages (
    id bigint NOT NULL,
    subscription_id bigint NOT NULL,
    user_id bigint NOT NULL,
    event_id bigint NOT NULL,
    occurrence_id bigint NOT NULL,
    registration_id bigint,
    action character varying(20) NOT NULL,
    used_at timestamp(0) without time zone NOT NULL,
    returned_at timestamp(0) without time zone,
    note character varying(255),
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: subscription_usages_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.subscription_usages_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: subscription_usages_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.subscription_usages_id_seq OWNED BY public.subscription_usages.id;


--
-- Name: subscriptions; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.subscriptions (
    id bigint NOT NULL,
    user_id bigint NOT NULL,
    template_id bigint NOT NULL,
    organizer_id bigint NOT NULL,
    starts_at date NOT NULL,
    expires_at date,
    visits_total smallint NOT NULL,
    visits_used smallint DEFAULT '0'::smallint NOT NULL,
    visits_remaining smallint NOT NULL,
    status character varying(20) DEFAULT 'active'::character varying NOT NULL,
    frozen_at date,
    frozen_until date,
    auto_booking boolean DEFAULT false NOT NULL,
    auto_booking_event_ids json,
    payment_id bigint,
    payment_status character varying(20),
    issued_by bigint,
    issue_reason character varying(255),
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: subscriptions_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.subscriptions_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: subscriptions_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.subscriptions_id_seq OWNED BY public.subscriptions.id;


--
-- Name: team_substitutions; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.team_substitutions (
    id bigint NOT NULL,
    league_id bigint NOT NULL,
    occurrence_id bigint NOT NULL,
    team_id bigint NOT NULL,
    original_player_id bigint NOT NULL,
    substitute_player_id bigint NOT NULL,
    substitute_source character varying(20) NOT NULL,
    initiated_by character varying(20) NOT NULL,
    captain_confirmed_at timestamp(0) without time zone,
    substitute_confirmed_at timestamp(0) without time zone,
    status character varying(20) DEFAULT 'pending'::character varying NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: team_substitutions_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.team_substitutions_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: team_substitutions_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.team_substitutions_id_seq OWNED BY public.team_substitutions.id;


--
-- Name: telegram_notify_bindings; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.telegram_notify_bindings (
    id bigint NOT NULL,
    user_id bigint NOT NULL,
    token character varying(255) NOT NULL,
    telegram_chat_id character varying(255),
    completed_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    expires_at timestamp(0) without time zone,
    used_at timestamp(0) without time zone,
    raw_update jsonb,
    created_by_admin_id bigint,
    source character varying(16)
);


--
-- Name: telegram_notify_bindings_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.telegram_notify_bindings_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: telegram_notify_bindings_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.telegram_notify_bindings_id_seq OWNED BY public.telegram_notify_bindings.id;


--
-- Name: test_migration_probe; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.test_migration_probe (
    id bigint
);


--
-- Name: tournament_group_teams; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.tournament_group_teams (
    id bigint NOT NULL,
    group_id bigint NOT NULL,
    team_id bigint NOT NULL,
    seed smallint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: tournament_group_teams_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.tournament_group_teams_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: tournament_group_teams_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.tournament_group_teams_id_seq OWNED BY public.tournament_group_teams.id;


--
-- Name: tournament_groups; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.tournament_groups (
    id bigint NOT NULL,
    stage_id bigint NOT NULL,
    name character varying(255) NOT NULL,
    sort_order smallint DEFAULT '1'::smallint NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    courts json
);


--
-- Name: tournament_groups_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.tournament_groups_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: tournament_groups_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.tournament_groups_id_seq OWNED BY public.tournament_groups.id;


--
-- Name: tournament_league_teams; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.tournament_league_teams (
    id bigint NOT NULL,
    league_id bigint NOT NULL,
    team_id bigint,
    user_id bigint,
    status character varying(255) DEFAULT 'active'::character varying NOT NULL,
    joined_at timestamp(0) without time zone,
    left_at timestamp(0) without time zone,
    reserve_position smallint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: tournament_league_teams_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.tournament_league_teams_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: tournament_league_teams_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.tournament_league_teams_id_seq OWNED BY public.tournament_league_teams.id;


--
-- Name: tournament_leagues; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.tournament_leagues (
    id bigint NOT NULL,
    season_id bigint NOT NULL,
    name character varying(255) NOT NULL,
    level smallint DEFAULT '1'::smallint NOT NULL,
    sort_order smallint DEFAULT '1'::smallint NOT NULL,
    max_teams smallint,
    config jsonb,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: tournament_leagues_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.tournament_leagues_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: tournament_leagues_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.tournament_leagues_id_seq OWNED BY public.tournament_leagues.id;


--
-- Name: tournament_matches; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.tournament_matches (
    id bigint NOT NULL,
    stage_id bigint NOT NULL,
    group_id bigint,
    round smallint DEFAULT '1'::smallint NOT NULL,
    bracket_position character varying(255),
    match_number smallint DEFAULT '1'::smallint NOT NULL,
    team_home_id bigint,
    team_away_id bigint,
    court character varying(255),
    scheduled_at timestamp(0) without time zone,
    status character varying(255) DEFAULT 'scheduled'::character varying NOT NULL,
    winner_team_id bigint,
    score_home jsonb,
    score_away jsonb,
    sets_home smallint DEFAULT '0'::smallint NOT NULL,
    sets_away smallint DEFAULT '0'::smallint NOT NULL,
    total_points_home smallint DEFAULT '0'::smallint NOT NULL,
    total_points_away smallint DEFAULT '0'::smallint NOT NULL,
    next_match_id bigint,
    next_match_slot character varying(255),
    loser_next_match_id bigint,
    loser_next_match_slot character varying(255),
    scored_by_user_id bigint,
    scored_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    is_tiebreaker boolean DEFAULT false NOT NULL,
    notified_upcoming_at timestamp(0) without time zone,
    meta jsonb,
    stats_processed_at timestamp(0) without time zone,
    elo_processed_at timestamp(0) without time zone,
    last_seq integer DEFAULT 0 NOT NULL,
    court_id bigint,
    court_assigned_by character varying(10),
    started_at timestamp(0) without time zone
);


--
-- Name: tournament_matches_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.tournament_matches_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: tournament_matches_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.tournament_matches_id_seq OWNED BY public.tournament_matches.id;


--
-- Name: tournament_season_events; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.tournament_season_events (
    id bigint NOT NULL,
    season_id bigint NOT NULL,
    league_id bigint NOT NULL,
    event_id bigint NOT NULL,
    round_number smallint DEFAULT '1'::smallint NOT NULL,
    status character varying(255) DEFAULT 'pending'::character varying NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    occurrence_id bigint,
    synced_at timestamp(0) without time zone
);


--
-- Name: tournament_season_events_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.tournament_season_events_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: tournament_season_events_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.tournament_season_events_id_seq OWNED BY public.tournament_season_events.id;


--
-- Name: tournament_season_stats; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.tournament_season_stats (
    id bigint NOT NULL,
    season_id bigint NOT NULL,
    league_id bigint NOT NULL,
    user_id bigint NOT NULL,
    rounds_played smallint DEFAULT '0'::smallint NOT NULL,
    matches_played smallint DEFAULT '0'::smallint NOT NULL,
    matches_won smallint DEFAULT '0'::smallint NOT NULL,
    sets_won smallint DEFAULT '0'::smallint NOT NULL,
    sets_lost smallint DEFAULT '0'::smallint NOT NULL,
    points_scored integer DEFAULT 0 NOT NULL,
    points_conceded integer DEFAULT 0 NOT NULL,
    match_win_rate numeric(5,2) DEFAULT '0'::numeric NOT NULL,
    set_win_rate numeric(5,2) DEFAULT '0'::numeric NOT NULL,
    best_placement smallint,
    current_streak smallint DEFAULT '0'::smallint NOT NULL,
    elo_season smallint DEFAULT '1500'::smallint NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    mu_season numeric(6,3) DEFAULT '25'::numeric NOT NULL,
    sigma_season numeric(6,3) DEFAULT 8.333 NOT NULL
);


--
-- Name: tournament_season_stats_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.tournament_season_stats_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: tournament_season_stats_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.tournament_season_stats_id_seq OWNED BY public.tournament_season_stats.id;


--
-- Name: tournament_seasons; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.tournament_seasons (
    id bigint NOT NULL,
    organizer_id bigint NOT NULL,
    name character varying(255) NOT NULL,
    slug character varying(255) NOT NULL,
    direction character varying(255) DEFAULT 'classic'::character varying NOT NULL,
    starts_at date,
    ends_at date,
    status character varying(255) DEFAULT 'draft'::character varying NOT NULL,
    config jsonb,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    league_id bigint
);


--
-- Name: tournament_seasons_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.tournament_seasons_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: tournament_seasons_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.tournament_seasons_id_seq OWNED BY public.tournament_seasons.id;


--
-- Name: tournament_stages; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.tournament_stages (
    id bigint NOT NULL,
    event_id bigint NOT NULL,
    type character varying(255) NOT NULL,
    name character varying(255) NOT NULL,
    sort_order smallint DEFAULT '1'::smallint NOT NULL,
    config jsonb,
    status character varying(255) DEFAULT 'pending'::character varying NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    occurrence_id bigint,
    division_tier smallint
);


--
-- Name: tournament_stages_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.tournament_stages_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: tournament_stages_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.tournament_stages_id_seq OWNED BY public.tournament_stages.id;


--
-- Name: tournament_standings; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.tournament_standings (
    id bigint NOT NULL,
    stage_id bigint NOT NULL,
    group_id bigint,
    team_id bigint NOT NULL,
    played smallint DEFAULT '0'::smallint NOT NULL,
    wins smallint DEFAULT '0'::smallint NOT NULL,
    losses smallint DEFAULT '0'::smallint NOT NULL,
    draws smallint DEFAULT '0'::smallint NOT NULL,
    sets_won smallint DEFAULT '0'::smallint NOT NULL,
    sets_lost smallint DEFAULT '0'::smallint NOT NULL,
    points_scored integer DEFAULT 0 NOT NULL,
    points_conceded integer DEFAULT 0 NOT NULL,
    rating_points smallint DEFAULT '0'::smallint NOT NULL,
    rank smallint DEFAULT '0'::smallint NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: tournament_standings_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.tournament_standings_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: tournament_standings_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.tournament_standings_id_seq OWNED BY public.tournament_standings.id;


--
-- Name: tournament_tiebreaker_sets; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.tournament_tiebreaker_sets (
    id bigint NOT NULL,
    stage_id bigint NOT NULL,
    group_id bigint NOT NULL,
    team_ids json NOT NULL,
    team_ids_key character varying(200) NOT NULL,
    method character varying(255),
    match_settings json,
    resolved_order json,
    status character varying(255) DEFAULT 'pending'::character varying NOT NULL,
    resolved_by_user_id bigint,
    resolved_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    CONSTRAINT tournament_tiebreaker_sets_method_check CHECK (((method)::text = ANY ((ARRAY['full_diff'::character varying, 'match'::character varying, 'lottery'::character varying])::text[]))),
    CONSTRAINT tournament_tiebreaker_sets_status_check CHECK (((status)::text = ANY ((ARRAY['pending'::character varying, 'resolved'::character varying])::text[])))
);


--
-- Name: tournament_tiebreaker_sets_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.tournament_tiebreaker_sets_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: tournament_tiebreaker_sets_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.tournament_tiebreaker_sets_id_seq OWNED BY public.tournament_tiebreaker_sets.id;


--
-- Name: tournament_tiebreakers; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.tournament_tiebreakers (
    id bigint NOT NULL,
    stage_id bigint NOT NULL,
    group_id bigint NOT NULL,
    team_a_id bigint NOT NULL,
    team_b_id bigint NOT NULL,
    method character varying(255),
    match_id bigint,
    winner_team_id bigint,
    status character varying(255) DEFAULT 'pending'::character varying NOT NULL,
    resolved_by_user_id bigint,
    resolved_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    CONSTRAINT tournament_tiebreakers_method_check CHECK (((method)::text = ANY ((ARRAY['match'::character varying, 'lottery'::character varying])::text[]))),
    CONSTRAINT tournament_tiebreakers_status_check CHECK (((status)::text = ANY ((ARRAY['pending'::character varying, 'resolved'::character varying])::text[])))
);


--
-- Name: tournament_tiebreakers_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.tournament_tiebreakers_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: tournament_tiebreakers_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.tournament_tiebreakers_id_seq OWNED BY public.tournament_tiebreakers.id;


--
-- Name: trainer_profiles; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.trainer_profiles (
    id bigint NOT NULL,
    user_id bigint NOT NULL,
    specialization character varying(255),
    bio text,
    experience_years smallint,
    is_public boolean DEFAULT true NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: trainer_profiles_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.trainer_profiles_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: trainer_profiles_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.trainer_profiles_id_seq OWNED BY public.trainer_profiles.id;


--
-- Name: trainer_ratings; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.trainer_ratings (
    id bigint NOT NULL,
    occurrence_id bigint NOT NULL,
    trainer_user_id bigint NOT NULL,
    rater_user_id bigint NOT NULL,
    score smallint NOT NULL,
    comment text,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    CONSTRAINT trainer_ratings_score_check CHECK (((score >= 1) AND (score <= 10)))
);


--
-- Name: trainer_ratings_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.trainer_ratings_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: trainer_ratings_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.trainer_ratings_id_seq OWNED BY public.trainer_ratings.id;


--
-- Name: upcoming_block_stats; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.upcoming_block_stats (
    id bigint NOT NULL,
    event_id bigint NOT NULL,
    day date NOT NULL,
    impressions integer DEFAULT 0 NOT NULL,
    clicks integer DEFAULT 0 NOT NULL,
    dismissals integer DEFAULT 0 NOT NULL
);


--
-- Name: upcoming_block_stats_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.upcoming_block_stats_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: upcoming_block_stats_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.upcoming_block_stats_id_seq OWNED BY public.upcoming_block_stats.id;


--
-- Name: upcoming_dismissals; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.upcoming_dismissals (
    id bigint NOT NULL,
    user_id bigint NOT NULL,
    event_id bigint NOT NULL,
    created_at timestamp(0) without time zone DEFAULT CURRENT_TIMESTAMP NOT NULL
);


--
-- Name: upcoming_dismissals_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.upcoming_dismissals_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: upcoming_dismissals_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.upcoming_dismissals_id_seq OWNED BY public.upcoming_dismissals.id;


--
-- Name: user_beach_zones; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.user_beach_zones (
    id bigint NOT NULL,
    user_id bigint NOT NULL,
    zone smallint NOT NULL,
    is_primary boolean DEFAULT false NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: user_beach_zones_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.user_beach_zones_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: user_beach_zones_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.user_beach_zones_id_seq OWNED BY public.user_beach_zones.id;


--
-- Name: user_classic_positions; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.user_classic_positions (
    id bigint NOT NULL,
    user_id bigint NOT NULL,
    "position" character varying(255) NOT NULL,
    is_primary boolean DEFAULT false NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: user_classic_positions_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.user_classic_positions_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: user_classic_positions_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.user_classic_positions_id_seq OWNED BY public.user_classic_positions.id;


--
-- Name: user_consents; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.user_consents (
    id bigint NOT NULL,
    user_id bigint NOT NULL,
    type character varying(255) NOT NULL,
    document_version character varying(255) NOT NULL,
    locale character varying(10),
    accepted_at timestamp(0) without time zone NOT NULL,
    created_at timestamp(0) without time zone DEFAULT CURRENT_TIMESTAMP NOT NULL
);


--
-- Name: user_consents_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.user_consents_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: user_consents_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.user_consents_id_seq OWNED BY public.user_consents.id;


--
-- Name: user_level_votes; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.user_level_votes (
    id bigint NOT NULL,
    voter_id bigint NOT NULL,
    target_id bigint NOT NULL,
    direction character varying(10) NOT NULL,
    level smallint NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: user_level_votes_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.user_level_votes_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: user_level_votes_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.user_level_votes_id_seq OWNED BY public.user_level_votes.id;


--
-- Name: user_notification_channels; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.user_notification_channels (
    id bigint NOT NULL,
    user_id bigint NOT NULL,
    platform character varying(32) NOT NULL,
    title character varying(255),
    chat_id character varying(191) NOT NULL,
    is_verified boolean DEFAULT false NOT NULL,
    meta json,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    verified_at timestamp(0) without time zone,
    bot_type character varying(255) DEFAULT 'system'::character varying NOT NULL,
    user_bot_token text,
    user_bot_username character varying(64),
    user_bot_verified_at timestamp(0) without time zone
);


--
-- Name: user_notification_channels_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.user_notification_channels_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: user_notification_channels_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.user_notification_channels_id_seq OWNED BY public.user_notification_channels.id;


--
-- Name: user_notifications; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.user_notifications (
    id bigint NOT NULL,
    user_id bigint NOT NULL,
    type character varying(64) NOT NULL,
    title character varying(255) NOT NULL,
    body text,
    payload jsonb,
    read_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: user_notifications_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.user_notifications_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: user_notifications_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.user_notifications_id_seq OWNED BY public.user_notifications.id;


--
-- Name: user_play_likes; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.user_play_likes (
    id bigint NOT NULL,
    liker_id bigint NOT NULL,
    target_id bigint NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: user_play_likes_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.user_play_likes_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: user_play_likes_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.user_play_likes_id_seq OWNED BY public.user_play_likes.id;


--
-- Name: user_restrictions; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.user_restrictions (
    id bigint NOT NULL,
    user_id bigint NOT NULL,
    scope character varying(20) NOT NULL,
    ends_at timestamp(0) without time zone,
    event_ids json,
    reason text,
    created_by bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    organizer_id bigint
);


--
-- Name: user_restrictions_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.user_restrictions_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: user_restrictions_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.user_restrictions_id_seq OWNED BY public.user_restrictions.id;


--
-- Name: user_team_members; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.user_team_members (
    id bigint NOT NULL,
    user_team_id bigint NOT NULL,
    user_id bigint NOT NULL,
    role_code character varying(32) DEFAULT 'player'::character varying NOT NULL,
    position_code character varying(32),
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    is_reserve boolean DEFAULT false NOT NULL
);


--
-- Name: user_team_members_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.user_team_members_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: user_team_members_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.user_team_members_id_seq OWNED BY public.user_team_members.id;


--
-- Name: user_teams; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.user_teams (
    id bigint NOT NULL,
    user_id bigint NOT NULL,
    name character varying(255) NOT NULL,
    direction character varying(32) DEFAULT 'classic'::character varying NOT NULL,
    subtype character varying(16),
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: user_teams_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.user_teams_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: user_teams_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.user_teams_id_seq OWNED BY public.user_teams.id;


--
-- Name: users; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.users (
    id bigint NOT NULL,
    name character varying(255) NOT NULL,
    email character varying(255) NOT NULL,
    email_verified_at timestamp(0) without time zone,
    password character varying(255) NOT NULL,
    remember_token character varying(100),
    current_team_id bigint,
    profile_photo_path character varying(2048),
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    two_factor_secret text,
    two_factor_recovery_codes text,
    two_factor_confirmed_at timestamp(0) without time zone,
    telegram_id character varying(255),
    telegram_username character varying(255),
    last_name character varying(255),
    first_name character varying(255),
    patronymic character varying(255),
    phone character varying(255),
    phone_verified_at timestamp(0) without time zone,
    vk_id character varying(255),
    vk_email character varying(255),
    classic_level smallint,
    beach_level smallint,
    birth_date date,
    beach_universal boolean DEFAULT false NOT NULL,
    city_id bigint,
    role character varying(255) DEFAULT 'user'::character varying NOT NULL,
    gender character varying(1),
    height_cm smallint,
    deleted_at timestamp(0) without time zone,
    yandex_id character varying(255),
    yandex_email character varying(255),
    yandex_phone character varying(255),
    yandex_avatar character varying(255),
    telegram_phone character varying(64),
    vk_phone character varying(64),
    allow_user_contact boolean DEFAULT true NOT NULL,
    max_chat_id character varying(255),
    max_linked_at timestamp(0) without time zone,
    max_notifications_enabled boolean DEFAULT false NOT NULL,
    avatar_media_id bigint,
    telegram_notify_chat_id character varying(255),
    telegram_notify_linked_at timestamp(0) without time zone,
    vk_notify_user_id character varying(255),
    vk_notify_linked_at timestamp(0) without time zone,
    is_bot boolean DEFAULT false NOT NULL,
    hide_age boolean DEFAULT false NOT NULL,
    is_test boolean DEFAULT false NOT NULL,
    merged_into_user_id bigint,
    notify_player_registrations boolean DEFAULT false NOT NULL,
    profile_completed_at timestamp(0) without time zone,
    biometric_token character varying(64),
    is_hidden boolean DEFAULT false NOT NULL,
    apple_id character varying(255),
    google_id character varying(255),
    locale character varying(5) DEFAULT 'ru'::character varying NOT NULL,
    is_club_manager boolean DEFAULT false NOT NULL,
    telegram_notifications_enabled boolean DEFAULT true NOT NULL,
    vk_notifications_enabled boolean DEFAULT true NOT NULL,
    notify_new_events_in_city boolean DEFAULT true NOT NULL,
    telegram_user_id character varying(255),
    brand_id bigint,
    is_placeholder boolean DEFAULT false NOT NULL,
    created_by_user_id bigint,
    country_code character varying(2) DEFAULT 'RU'::character varying NOT NULL,
    registration_notify_channel_id bigint,
    registration_notify_also_dm boolean DEFAULT false NOT NULL,
    registration_notify_thread_id bigint,
    max_user_id character varying(64),
    upcoming_hidden_until timestamp(0) without time zone,
    events_filters jsonb,
    club_report_monthly boolean DEFAULT false NOT NULL,
    classic_rating_confirmed_at timestamp(0) without time zone,
    classic_rating_confirmed_by bigint,
    beach_rating_confirmed_at timestamp(0) without time zone,
    beach_rating_confirmed_by bigint,
    classic_rating numeric(3,2),
    classic_rating_source character varying(16),
    classic_rating_updated_at timestamp(0) without time zone,
    beach_rating numeric(3,2),
    beach_rating_source character varying(16),
    beach_rating_updated_at timestamp(0) without time zone,
    classic_rating_provisional boolean DEFAULT false NOT NULL,
    beach_rating_provisional boolean DEFAULT false NOT NULL,
    classic_rating_games integer DEFAULT 0 NOT NULL,
    beach_rating_games integer DEFAULT 0 NOT NULL,
    organizer_rules_accepted_at timestamp(0) without time zone,
    can_adjust_rating boolean DEFAULT false NOT NULL,
    classic_rating_confirmed_value numeric(3,2),
    beach_rating_confirmed_value numeric(3,2),
    max_notify_linked_at timestamp(0) without time zone,
    notify_card_hidden_until timestamp(0) without time zone,
    notify_card_dismiss_count smallint DEFAULT '0'::smallint NOT NULL,
    notify_line_shown_at timestamp(0) without time zone
);


--
-- Name: users_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.users_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: users_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.users_id_seq OWNED BY public.users.id;


--
-- Name: virtual_wallets; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.virtual_wallets (
    id bigint NOT NULL,
    user_id bigint NOT NULL,
    organizer_id bigint NOT NULL,
    balance_minor integer DEFAULT 0 NOT NULL,
    currency character varying(3) DEFAULT 'RUB'::character varying NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: virtual_wallets_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.virtual_wallets_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: virtual_wallets_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.virtual_wallets_id_seq OWNED BY public.virtual_wallets.id;


--
-- Name: vk_notify_bindings; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.vk_notify_bindings (
    id bigint NOT NULL,
    user_id bigint NOT NULL,
    token character varying(255) NOT NULL,
    vk_user_id character varying(255),
    completed_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    expires_at timestamp(0) without time zone,
    used_at timestamp(0) without time zone,
    raw_update jsonb,
    created_by_admin_id bigint
);


--
-- Name: vk_notify_bindings_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.vk_notify_bindings_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: vk_notify_bindings_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.vk_notify_bindings_id_seq OWNED BY public.vk_notify_bindings.id;


--
-- Name: volleyball_schools; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.volleyball_schools (
    id bigint NOT NULL,
    organizer_id bigint NOT NULL,
    slug character varying(255) NOT NULL,
    name character varying(255) NOT NULL,
    direction character varying(20) DEFAULT 'classic'::character varying NOT NULL,
    description text,
    city character varying(255),
    phone character varying(255),
    email character varying(255),
    website character varying(255),
    is_published boolean DEFAULT false NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    vk_url character varying(255),
    tg_url character varying(255),
    max_url character varying(255),
    city_id bigint,
    logo_media_id bigint,
    cover_media_id bigint,
    cover_media_ids jsonb
);


--
-- Name: volleyball_schools_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.volleyball_schools_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: volleyball_schools_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.volleyball_schools_id_seq OWNED BY public.volleyball_schools.id;


--
-- Name: wallet_transactions; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.wallet_transactions (
    id bigint NOT NULL,
    wallet_id bigint NOT NULL,
    type character varying(20) NOT NULL,
    amount_minor integer NOT NULL,
    currency character varying(3) DEFAULT 'RUB'::character varying NOT NULL,
    reason character varying(50),
    event_id bigint,
    occurrence_id bigint,
    payment_id bigint,
    description character varying(255),
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);


--
-- Name: wallet_transactions_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.wallet_transactions_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: wallet_transactions_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.wallet_transactions_id_seq OWNED BY public.wallet_transactions.id;


--
-- Name: account_delete_requests id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.account_delete_requests ALTER COLUMN id SET DEFAULT nextval('public.account_delete_requests_id_seq'::regclass);


--
-- Name: account_link_audits id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.account_link_audits ALTER COLUMN id SET DEFAULT nextval('public.account_link_audits_id_seq'::regclass);


--
-- Name: account_link_codes id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.account_link_codes ALTER COLUMN id SET DEFAULT nextval('public.account_link_codes_id_seq'::regclass);


--
-- Name: account_links id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.account_links ALTER COLUMN id SET DEFAULT nextval('public.account_links_id_seq'::regclass);


--
-- Name: activity_hr_samples id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.activity_hr_samples ALTER COLUMN id SET DEFAULT nextval('public.activity_hr_samples_id_seq'::regclass);


--
-- Name: activity_jump_events id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.activity_jump_events ALTER COLUMN id SET DEFAULT nextval('public.activity_jump_events_id_seq'::regclass);


--
-- Name: activity_record_prompts id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.activity_record_prompts ALTER COLUMN id SET DEFAULT nextval('public.activity_record_prompts_id_seq'::regclass);


--
-- Name: activity_sessions id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.activity_sessions ALTER COLUMN id SET DEFAULT nextval('public.activity_sessions_id_seq'::regclass);


--
-- Name: admin_audits id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.admin_audits ALTER COLUMN id SET DEFAULT nextval('public.admin_audits_id_seq'::regclass);


--
-- Name: app_settings id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.app_settings ALTER COLUMN id SET DEFAULT nextval('public.app_settings_id_seq'::regclass);


--
-- Name: athlete_devices id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.athlete_devices ALTER COLUMN id SET DEFAULT nextval('public.athlete_devices_id_seq'::regclass);


--
-- Name: athlete_profiles id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.athlete_profiles ALTER COLUMN id SET DEFAULT nextval('public.athlete_profiles_id_seq'::regclass);


--
-- Name: auth_login_events id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.auth_login_events ALTER COLUMN id SET DEFAULT nextval('public.auth_login_events_id_seq'::regclass);


--
-- Name: biometric_devices id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.biometric_devices ALTER COLUMN id SET DEFAULT nextval('public.biometric_devices_id_seq'::regclass);


--
-- Name: brands id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.brands ALTER COLUMN id SET DEFAULT nextval('public.brands_id_seq'::regclass);


--
-- Name: broadcast_channels id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.broadcast_channels ALTER COLUMN id SET DEFAULT nextval('public.broadcast_channels_id_seq'::regclass);


--
-- Name: broadcast_court_overrides id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.broadcast_court_overrides ALTER COLUMN id SET DEFAULT nextval('public.broadcast_court_overrides_id_seq'::regclass);


--
-- Name: broadcast_destinations id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.broadcast_destinations ALTER COLUMN id SET DEFAULT nextval('public.broadcast_destinations_id_seq'::regclass);


--
-- Name: broadcast_links id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.broadcast_links ALTER COLUMN id SET DEFAULT nextval('public.broadcast_links_id_seq'::regclass);


--
-- Name: broadcast_recipients id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.broadcast_recipients ALTER COLUMN id SET DEFAULT nextval('public.broadcast_recipients_id_seq'::regclass);


--
-- Name: broadcast_settings id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.broadcast_settings ALTER COLUMN id SET DEFAULT nextval('public.broadcast_settings_id_seq'::regclass);


--
-- Name: broadcast_team_styles id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.broadcast_team_styles ALTER COLUMN id SET DEFAULT nextval('public.broadcast_team_styles_id_seq'::regclass);


--
-- Name: broadcasts id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.broadcasts ALTER COLUMN id SET DEFAULT nextval('public.broadcasts_id_seq'::regclass);


--
-- Name: channel_bind_requests id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.channel_bind_requests ALTER COLUMN id SET DEFAULT nextval('public.channel_bind_requests_id_seq'::regclass);


--
-- Name: channel_publish_logs id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.channel_publish_logs ALTER COLUMN id SET DEFAULT nextval('public.channel_publish_logs_id_seq'::regclass);


--
-- Name: cities id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.cities ALTER COLUMN id SET DEFAULT nextval('public.cities_id_seq'::regclass);


--
-- Name: city_additions id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.city_additions ALTER COLUMN id SET DEFAULT nextval('public.city_additions_id_seq'::regclass);


--
-- Name: city_aliases id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.city_aliases ALTER COLUMN id SET DEFAULT nextval('public.city_aliases_id_seq'::regclass);


--
-- Name: club_organizer_trust id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.club_organizer_trust ALTER COLUMN id SET DEFAULT nextval('public.club_organizer_trust_id_seq'::regclass);


--
-- Name: coupon_templates id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.coupon_templates ALTER COLUMN id SET DEFAULT nextval('public.coupon_templates_id_seq'::regclass);


--
-- Name: coupons id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.coupons ALTER COLUMN id SET DEFAULT nextval('public.coupons_id_seq'::regclass);


--
-- Name: court_bookings id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.court_bookings ALTER COLUMN id SET DEFAULT nextval('public.court_bookings_id_seq'::regclass);


--
-- Name: court_price_rules id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.court_price_rules ALTER COLUMN id SET DEFAULT nextval('public.court_price_rules_id_seq'::regclass);


--
-- Name: device_tokens id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.device_tokens ALTER COLUMN id SET DEFAULT nextval('public.device_tokens_id_seq'::regclass);


--
-- Name: event_channel_messages id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_channel_messages ALTER COLUMN id SET DEFAULT nextval('public.event_channel_messages_id_seq'::regclass);


--
-- Name: event_courts id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_courts ALTER COLUMN id SET DEFAULT nextval('public.event_courts_id_seq'::regclass);


--
-- Name: event_drafts id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_drafts ALTER COLUMN id SET DEFAULT nextval('public.event_drafts_id_seq'::regclass);


--
-- Name: event_game_settings id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_game_settings ALTER COLUMN id SET DEFAULT nextval('public.event_game_settings_id_seq'::regclass);


--
-- Name: event_jersey_numbers id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_jersey_numbers ALTER COLUMN id SET DEFAULT nextval('public.event_jersey_numbers_id_seq'::regclass);


--
-- Name: event_likes id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_likes ALTER COLUMN id SET DEFAULT nextval('public.event_likes_id_seq'::regclass);


--
-- Name: event_notification_channels id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_notification_channels ALTER COLUMN id SET DEFAULT nextval('public.event_notification_channels_id_seq'::regclass);


--
-- Name: event_occurrence_game_settings id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_occurrence_game_settings ALTER COLUMN id SET DEFAULT nextval('public.event_occurrence_game_settings_id_seq'::regclass);


--
-- Name: event_occurrence_quorum_log id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_occurrence_quorum_log ALTER COLUMN id SET DEFAULT nextval('public.event_occurrence_quorum_log_id_seq'::regclass);


--
-- Name: event_occurrence_trainers id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_occurrence_trainers ALTER COLUMN id SET DEFAULT nextval('public.event_occurrence_trainers_id_seq'::regclass);


--
-- Name: event_occurrences id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_occurrences ALTER COLUMN id SET DEFAULT nextval('public.event_occurrences_id_seq'::regclass);


--
-- Name: event_private_accesses id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_private_accesses ALTER COLUMN id SET DEFAULT nextval('public.event_private_accesses_id_seq'::regclass);


--
-- Name: event_registration_group_invites id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_registration_group_invites ALTER COLUMN id SET DEFAULT nextval('public.event_registration_group_invites_id_seq'::regclass);


--
-- Name: event_registration_logs id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_registration_logs ALTER COLUMN id SET DEFAULT nextval('public.event_registration_logs_id_seq'::regclass);


--
-- Name: event_registrations id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_registrations ALTER COLUMN id SET DEFAULT nextval('public.event_registrations_id_seq'::regclass);


--
-- Name: event_role_slots id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_role_slots ALTER COLUMN id SET DEFAULT nextval('public.event_role_slots_id_seq'::regclass);


--
-- Name: event_team_applications id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_team_applications ALTER COLUMN id SET DEFAULT nextval('public.event_team_applications_id_seq'::regclass);


--
-- Name: event_team_invites id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_team_invites ALTER COLUMN id SET DEFAULT nextval('public.event_team_invites_id_seq'::regclass);


--
-- Name: event_team_member_audits id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_team_member_audits ALTER COLUMN id SET DEFAULT nextval('public.event_team_member_audits_id_seq'::regclass);


--
-- Name: event_team_members id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_team_members ALTER COLUMN id SET DEFAULT nextval('public.event_team_members_id_seq'::regclass);


--
-- Name: event_teams id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_teams ALTER COLUMN id SET DEFAULT nextval('public.event_teams_id_seq'::regclass);


--
-- Name: event_templates id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_templates ALTER COLUMN id SET DEFAULT nextval('public.event_templates_id_seq'::regclass);


--
-- Name: event_tournament_settings id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_tournament_settings ALTER COLUMN id SET DEFAULT nextval('public.event_tournament_settings_id_seq'::regclass);


--
-- Name: event_trainer_rates id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_trainer_rates ALTER COLUMN id SET DEFAULT nextval('public.event_trainer_rates_id_seq'::regclass);


--
-- Name: event_trainers id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_trainers ALTER COLUMN id SET DEFAULT nextval('public.event_trainers_id_seq'::regclass);


--
-- Name: events id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.events ALTER COLUMN id SET DEFAULT nextval('public.events_id_seq'::regclass);


--
-- Name: failed_jobs id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.failed_jobs ALTER COLUMN id SET DEFAULT nextval('public.failed_jobs_id_seq'::regclass);


--
-- Name: friendships id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.friendships ALTER COLUMN id SET DEFAULT nextval('public.friendships_id_seq'::regclass);


--
-- Name: jobs id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.jobs ALTER COLUMN id SET DEFAULT nextval('public.jobs_id_seq'::regclass);


--
-- Name: king_beach_standings id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.king_beach_standings ALTER COLUMN id SET DEFAULT nextval('public.king_beach_standings_id_seq'::regclass);


--
-- Name: king_of_court_events id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.king_of_court_events ALTER COLUMN id SET DEFAULT nextval('public.king_of_court_events_id_seq'::regclass);


--
-- Name: leagues id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.leagues ALTER COLUMN id SET DEFAULT nextval('public.leagues_id_seq'::regclass);


--
-- Name: level_scale_changes id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.level_scale_changes ALTER COLUMN id SET DEFAULT nextval('public.level_scale_changes_id_seq'::regclass);


--
-- Name: level_scale_items id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.level_scale_items ALTER COLUMN id SET DEFAULT nextval('public.level_scale_items_id_seq'::regclass);


--
-- Name: level_scale_regions id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.level_scale_regions ALTER COLUMN id SET DEFAULT nextval('public.level_scale_regions_id_seq'::regclass);


--
-- Name: level_scales id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.level_scales ALTER COLUMN id SET DEFAULT nextval('public.level_scales_id_seq'::regclass);


--
-- Name: level_schemes id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.level_schemes ALTER COLUMN id SET DEFAULT nextval('public.level_schemes_id_seq'::regclass);


--
-- Name: level_test_results id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.level_test_results ALTER COLUMN id SET DEFAULT nextval('public.level_test_results_id_seq'::regclass);


--
-- Name: location_courts id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.location_courts ALTER COLUMN id SET DEFAULT nextval('public.location_courts_id_seq'::regclass);


--
-- Name: location_directions id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.location_directions ALTER COLUMN id SET DEFAULT nextval('public.location_directions_id_seq'::regclass);


--
-- Name: location_working_hours id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.location_working_hours ALTER COLUMN id SET DEFAULT nextval('public.location_working_hours_id_seq'::regclass);


--
-- Name: locations id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.locations ALTER COLUMN id SET DEFAULT nextval('public.locations_id_seq'::regclass);


--
-- Name: match_action_log id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.match_action_log ALTER COLUMN id SET DEFAULT nextval('public.match_action_log_id_seq'::regclass);


--
-- Name: match_lineup_events id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.match_lineup_events ALTER COLUMN id SET DEFAULT nextval('public.match_lineup_events_id_seq'::regclass);


--
-- Name: match_player_stats id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.match_player_stats ALTER COLUMN id SET DEFAULT nextval('public.match_player_stats_id_seq'::regclass);


--
-- Name: match_rally_events id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.match_rally_events ALTER COLUMN id SET DEFAULT nextval('public.match_rally_events_id_seq'::regclass);


--
-- Name: match_serve_firsts id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.match_serve_firsts ALTER COLUMN id SET DEFAULT nextval('public.match_serve_firsts_id_seq'::regclass);


--
-- Name: match_serve_marks id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.match_serve_marks ALTER COLUMN id SET DEFAULT nextval('public.match_serve_marks_id_seq'::regclass);


--
-- Name: match_set_lineups id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.match_set_lineups ALTER COLUMN id SET DEFAULT nextval('public.match_set_lineups_id_seq'::regclass);


--
-- Name: match_set_starts id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.match_set_starts ALTER COLUMN id SET DEFAULT nextval('public.match_set_starts_id_seq'::regclass);


--
-- Name: max_bindings id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.max_bindings ALTER COLUMN id SET DEFAULT nextval('public.max_bindings_id_seq'::regclass);


--
-- Name: max_login_attempts id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.max_login_attempts ALTER COLUMN id SET DEFAULT nextval('public.max_login_attempts_id_seq'::regclass);


--
-- Name: media id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.media ALTER COLUMN id SET DEFAULT nextval('public.media_id_seq'::regclass);


--
-- Name: migrations id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.migrations ALTER COLUMN id SET DEFAULT nextval('public.migrations_id_seq'::regclass);


--
-- Name: notification_deliveries id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.notification_deliveries ALTER COLUMN id SET DEFAULT nextval('public.notification_deliveries_id_seq'::regclass);


--
-- Name: notification_templates id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.notification_templates ALTER COLUMN id SET DEFAULT nextval('public.notification_templates_id_seq'::regclass);


--
-- Name: occurrence_waitlist id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.occurrence_waitlist ALTER COLUMN id SET DEFAULT nextval('public.occurrence_waitlist_id_seq'::regclass);


--
-- Name: organizer_minor_approvals id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.organizer_minor_approvals ALTER COLUMN id SET DEFAULT nextval('public.organizer_minor_approvals_id_seq'::regclass);


--
-- Name: organizer_minor_level_asks id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.organizer_minor_level_asks ALTER COLUMN id SET DEFAULT nextval('public.organizer_minor_level_asks_id_seq'::regclass);


--
-- Name: organizer_requests id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.organizer_requests ALTER COLUMN id SET DEFAULT nextval('public.organizer_requests_id_seq'::regclass);


--
-- Name: organizer_staff id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.organizer_staff ALTER COLUMN id SET DEFAULT nextval('public.organizer_staff_id_seq'::regclass);


--
-- Name: organizer_subscriptions id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.organizer_subscriptions ALTER COLUMN id SET DEFAULT nextval('public.organizer_subscriptions_id_seq'::regclass);


--
-- Name: organizer_widgets id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.organizer_widgets ALTER COLUMN id SET DEFAULT nextval('public.organizer_widgets_id_seq'::regclass);


--
-- Name: page_views id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.page_views ALTER COLUMN id SET DEFAULT nextval('public.page_views_id_seq'::regclass);


--
-- Name: payment_late_marks id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.payment_late_marks ALTER COLUMN id SET DEFAULT nextval('public.payment_late_marks_id_seq'::regclass);


--
-- Name: payment_settings id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.payment_settings ALTER COLUMN id SET DEFAULT nextval('public.payment_settings_id_seq'::regclass);


--
-- Name: payments id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.payments ALTER COLUMN id SET DEFAULT nextval('public.payments_id_seq'::regclass);


--
-- Name: personal_access_tokens id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.personal_access_tokens ALTER COLUMN id SET DEFAULT nextval('public.personal_access_tokens_id_seq'::regclass);


--
-- Name: platform_payment_settings id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.platform_payment_settings ALTER COLUMN id SET DEFAULT nextval('public.platform_payment_settings_id_seq'::regclass);


--
-- Name: player_career_stats id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.player_career_stats ALTER COLUMN id SET DEFAULT nextval('public.player_career_stats_id_seq'::regclass);


--
-- Name: player_follows id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.player_follows ALTER COLUMN id SET DEFAULT nextval('public.player_follows_id_seq'::regclass);


--
-- Name: player_opponent_stats id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.player_opponent_stats ALTER COLUMN id SET DEFAULT nextval('public.player_opponent_stats_id_seq'::regclass);


--
-- Name: player_pair_stats id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.player_pair_stats ALTER COLUMN id SET DEFAULT nextval('public.player_pair_stats_id_seq'::regclass);


--
-- Name: player_rating_adjustments id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.player_rating_adjustments ALTER COLUMN id SET DEFAULT nextval('public.player_rating_adjustments_id_seq'::regclass);


--
-- Name: player_rating_anchors id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.player_rating_anchors ALTER COLUMN id SET DEFAULT nextval('public.player_rating_anchors_id_seq'::regclass);


--
-- Name: player_rating_history id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.player_rating_history ALTER COLUMN id SET DEFAULT nextval('public.player_rating_history_id_seq'::regclass);


--
-- Name: player_rating_recalc id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.player_rating_recalc ALTER COLUMN id SET DEFAULT nextval('public.player_rating_recalc_id_seq'::regclass);


--
-- Name: player_rating_recalcs id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.player_rating_recalcs ALTER COLUMN id SET DEFAULT nextval('public.player_rating_recalcs_id_seq'::regclass);


--
-- Name: player_rating_snapshots id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.player_rating_snapshots ALTER COLUMN id SET DEFAULT nextval('public.player_rating_snapshots_id_seq'::regclass);


--
-- Name: player_rating_table_snapshots id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.player_rating_table_snapshots ALTER COLUMN id SET DEFAULT nextval('public.player_rating_table_snapshots_id_seq'::regclass);


--
-- Name: player_tournament_stats id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.player_tournament_stats ALTER COLUMN id SET DEFAULT nextval('public.player_tournament_stats_id_seq'::regclass);


--
-- Name: premium_auto_bookings id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.premium_auto_bookings ALTER COLUMN id SET DEFAULT nextval('public.premium_auto_bookings_id_seq'::regclass);


--
-- Name: premium_subscriptions id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.premium_subscriptions ALTER COLUMN id SET DEFAULT nextval('public.premium_subscriptions_id_seq'::regclass);


--
-- Name: profile_visits id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.profile_visits ALTER COLUMN id SET DEFAULT nextval('public.profile_visits_id_seq'::regclass);


--
-- Name: promotion_history id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.promotion_history ALTER COLUMN id SET DEFAULT nextval('public.promotion_history_id_seq'::regclass);


--
-- Name: rental_clients id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.rental_clients ALTER COLUMN id SET DEFAULT nextval('public.rental_clients_id_seq'::regclass);


--
-- Name: rental_widgets id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.rental_widgets ALTER COLUMN id SET DEFAULT nextval('public.rental_widgets_id_seq'::regclass);


--
-- Name: school_trainer_rates id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.school_trainer_rates ALTER COLUMN id SET DEFAULT nextval('public.school_trainer_rates_id_seq'::regclass);


--
-- Name: school_trainers id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.school_trainers ALTER COLUMN id SET DEFAULT nextval('public.school_trainers_id_seq'::regclass);


--
-- Name: staff_logs id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.staff_logs ALTER COLUMN id SET DEFAULT nextval('public.staff_logs_id_seq'::regclass);


--
-- Name: subscription_auto_bookings id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.subscription_auto_bookings ALTER COLUMN id SET DEFAULT nextval('public.subscription_auto_bookings_id_seq'::regclass);


--
-- Name: subscription_coupon_logs id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.subscription_coupon_logs ALTER COLUMN id SET DEFAULT nextval('public.subscription_coupon_logs_id_seq'::regclass);


--
-- Name: subscription_templates id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.subscription_templates ALTER COLUMN id SET DEFAULT nextval('public.subscription_templates_id_seq'::regclass);


--
-- Name: subscription_usages id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.subscription_usages ALTER COLUMN id SET DEFAULT nextval('public.subscription_usages_id_seq'::regclass);


--
-- Name: subscriptions id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.subscriptions ALTER COLUMN id SET DEFAULT nextval('public.subscriptions_id_seq'::regclass);


--
-- Name: team_substitutions id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.team_substitutions ALTER COLUMN id SET DEFAULT nextval('public.team_substitutions_id_seq'::regclass);


--
-- Name: telegram_notify_bindings id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.telegram_notify_bindings ALTER COLUMN id SET DEFAULT nextval('public.telegram_notify_bindings_id_seq'::regclass);


--
-- Name: tournament_group_teams id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tournament_group_teams ALTER COLUMN id SET DEFAULT nextval('public.tournament_group_teams_id_seq'::regclass);


--
-- Name: tournament_groups id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tournament_groups ALTER COLUMN id SET DEFAULT nextval('public.tournament_groups_id_seq'::regclass);


--
-- Name: tournament_league_teams id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tournament_league_teams ALTER COLUMN id SET DEFAULT nextval('public.tournament_league_teams_id_seq'::regclass);


--
-- Name: tournament_leagues id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tournament_leagues ALTER COLUMN id SET DEFAULT nextval('public.tournament_leagues_id_seq'::regclass);


--
-- Name: tournament_matches id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tournament_matches ALTER COLUMN id SET DEFAULT nextval('public.tournament_matches_id_seq'::regclass);


--
-- Name: tournament_season_events id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tournament_season_events ALTER COLUMN id SET DEFAULT nextval('public.tournament_season_events_id_seq'::regclass);


--
-- Name: tournament_season_stats id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tournament_season_stats ALTER COLUMN id SET DEFAULT nextval('public.tournament_season_stats_id_seq'::regclass);


--
-- Name: tournament_seasons id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tournament_seasons ALTER COLUMN id SET DEFAULT nextval('public.tournament_seasons_id_seq'::regclass);


--
-- Name: tournament_stages id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tournament_stages ALTER COLUMN id SET DEFAULT nextval('public.tournament_stages_id_seq'::regclass);


--
-- Name: tournament_standings id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tournament_standings ALTER COLUMN id SET DEFAULT nextval('public.tournament_standings_id_seq'::regclass);


--
-- Name: tournament_tiebreaker_sets id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tournament_tiebreaker_sets ALTER COLUMN id SET DEFAULT nextval('public.tournament_tiebreaker_sets_id_seq'::regclass);


--
-- Name: tournament_tiebreakers id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tournament_tiebreakers ALTER COLUMN id SET DEFAULT nextval('public.tournament_tiebreakers_id_seq'::regclass);


--
-- Name: trainer_profiles id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.trainer_profiles ALTER COLUMN id SET DEFAULT nextval('public.trainer_profiles_id_seq'::regclass);


--
-- Name: trainer_ratings id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.trainer_ratings ALTER COLUMN id SET DEFAULT nextval('public.trainer_ratings_id_seq'::regclass);


--
-- Name: upcoming_block_stats id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.upcoming_block_stats ALTER COLUMN id SET DEFAULT nextval('public.upcoming_block_stats_id_seq'::regclass);


--
-- Name: upcoming_dismissals id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.upcoming_dismissals ALTER COLUMN id SET DEFAULT nextval('public.upcoming_dismissals_id_seq'::regclass);


--
-- Name: user_beach_zones id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.user_beach_zones ALTER COLUMN id SET DEFAULT nextval('public.user_beach_zones_id_seq'::regclass);


--
-- Name: user_classic_positions id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.user_classic_positions ALTER COLUMN id SET DEFAULT nextval('public.user_classic_positions_id_seq'::regclass);


--
-- Name: user_consents id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.user_consents ALTER COLUMN id SET DEFAULT nextval('public.user_consents_id_seq'::regclass);


--
-- Name: user_level_votes id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.user_level_votes ALTER COLUMN id SET DEFAULT nextval('public.user_level_votes_id_seq'::regclass);


--
-- Name: user_notification_channels id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.user_notification_channels ALTER COLUMN id SET DEFAULT nextval('public.user_notification_channels_id_seq'::regclass);


--
-- Name: user_notifications id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.user_notifications ALTER COLUMN id SET DEFAULT nextval('public.user_notifications_id_seq'::regclass);


--
-- Name: user_play_likes id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.user_play_likes ALTER COLUMN id SET DEFAULT nextval('public.user_play_likes_id_seq'::regclass);


--
-- Name: user_restrictions id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.user_restrictions ALTER COLUMN id SET DEFAULT nextval('public.user_restrictions_id_seq'::regclass);


--
-- Name: user_team_members id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.user_team_members ALTER COLUMN id SET DEFAULT nextval('public.user_team_members_id_seq'::regclass);


--
-- Name: user_teams id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.user_teams ALTER COLUMN id SET DEFAULT nextval('public.user_teams_id_seq'::regclass);


--
-- Name: users id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.users ALTER COLUMN id SET DEFAULT nextval('public.users_id_seq'::regclass);


--
-- Name: virtual_wallets id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.virtual_wallets ALTER COLUMN id SET DEFAULT nextval('public.virtual_wallets_id_seq'::regclass);


--
-- Name: vk_notify_bindings id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.vk_notify_bindings ALTER COLUMN id SET DEFAULT nextval('public.vk_notify_bindings_id_seq'::regclass);


--
-- Name: volleyball_schools id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.volleyball_schools ALTER COLUMN id SET DEFAULT nextval('public.volleyball_schools_id_seq'::regclass);


--
-- Name: wallet_transactions id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.wallet_transactions ALTER COLUMN id SET DEFAULT nextval('public.wallet_transactions_id_seq'::regclass);


--
-- Name: account_delete_requests account_delete_requests_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.account_delete_requests
    ADD CONSTRAINT account_delete_requests_pkey PRIMARY KEY (id);


--
-- Name: account_link_audits account_link_audits_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.account_link_audits
    ADD CONSTRAINT account_link_audits_pkey PRIMARY KEY (id);


--
-- Name: account_link_codes account_link_codes_code_hash_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.account_link_codes
    ADD CONSTRAINT account_link_codes_code_hash_unique UNIQUE (code_hash);


--
-- Name: account_link_codes account_link_codes_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.account_link_codes
    ADD CONSTRAINT account_link_codes_pkey PRIMARY KEY (id);


--
-- Name: account_links account_links_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.account_links
    ADD CONSTRAINT account_links_pkey PRIMARY KEY (id);


--
-- Name: account_links account_links_provider_provider_user_id_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.account_links
    ADD CONSTRAINT account_links_provider_provider_user_id_unique UNIQUE (provider, provider_user_id);


--
-- Name: activity_hr_samples activity_hr_samples_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.activity_hr_samples
    ADD CONSTRAINT activity_hr_samples_pkey PRIMARY KEY (id);


--
-- Name: activity_hr_samples activity_hr_samples_session_id_t_offset_sec_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.activity_hr_samples
    ADD CONSTRAINT activity_hr_samples_session_id_t_offset_sec_unique UNIQUE (session_id, t_offset_sec);


--
-- Name: activity_jump_events activity_jump_events_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.activity_jump_events
    ADD CONSTRAINT activity_jump_events_pkey PRIMARY KEY (id);


--
-- Name: activity_jump_events activity_jump_events_session_id_t_offset_ms_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.activity_jump_events
    ADD CONSTRAINT activity_jump_events_session_id_t_offset_ms_unique UNIQUE (session_id, t_offset_ms);


--
-- Name: activity_record_prompts activity_record_prompts_occurrence_id_user_id_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.activity_record_prompts
    ADD CONSTRAINT activity_record_prompts_occurrence_id_user_id_unique UNIQUE (occurrence_id, user_id);


--
-- Name: activity_record_prompts activity_record_prompts_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.activity_record_prompts
    ADD CONSTRAINT activity_record_prompts_pkey PRIMARY KEY (id);


--
-- Name: activity_sessions activity_sessions_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.activity_sessions
    ADD CONSTRAINT activity_sessions_pkey PRIMARY KEY (id);


--
-- Name: activity_sessions activity_sessions_user_id_client_uuid_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.activity_sessions
    ADD CONSTRAINT activity_sessions_user_id_client_uuid_unique UNIQUE (user_id, client_uuid);


--
-- Name: admin_audits admin_audits_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.admin_audits
    ADD CONSTRAINT admin_audits_pkey PRIMARY KEY (id);


--
-- Name: app_settings app_settings_key_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.app_settings
    ADD CONSTRAINT app_settings_key_unique UNIQUE (key);


--
-- Name: app_settings app_settings_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.app_settings
    ADD CONSTRAINT app_settings_pkey PRIMARY KEY (id);


--
-- Name: athlete_devices athlete_devices_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.athlete_devices
    ADD CONSTRAINT athlete_devices_pkey PRIMARY KEY (id);


--
-- Name: athlete_profiles athlete_profiles_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.athlete_profiles
    ADD CONSTRAINT athlete_profiles_pkey PRIMARY KEY (id);


--
-- Name: athlete_profiles athlete_profiles_user_id_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.athlete_profiles
    ADD CONSTRAINT athlete_profiles_user_id_unique UNIQUE (user_id);


--
-- Name: auth_login_events auth_login_events_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.auth_login_events
    ADD CONSTRAINT auth_login_events_pkey PRIMARY KEY (id);


--
-- Name: biometric_devices biometric_devices_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.biometric_devices
    ADD CONSTRAINT biometric_devices_pkey PRIMARY KEY (id);


--
-- Name: biometric_devices biometric_devices_token_hash_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.biometric_devices
    ADD CONSTRAINT biometric_devices_token_hash_unique UNIQUE (token_hash);


--
-- Name: brands brands_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.brands
    ADD CONSTRAINT brands_pkey PRIMARY KEY (id);


--
-- Name: brands brands_slug_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.brands
    ADD CONSTRAINT brands_slug_unique UNIQUE (slug);


--
-- Name: brands brands_ua_suffix_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.brands
    ADD CONSTRAINT brands_ua_suffix_unique UNIQUE (ua_suffix);


--
-- Name: broadcast_channels broadcast_channels_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.broadcast_channels
    ADD CONSTRAINT broadcast_channels_pkey PRIMARY KEY (id);


--
-- Name: broadcast_court_overrides broadcast_court_overrides_court_id_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.broadcast_court_overrides
    ADD CONSTRAINT broadcast_court_overrides_court_id_unique UNIQUE (court_id);


--
-- Name: broadcast_court_overrides broadcast_court_overrides_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.broadcast_court_overrides
    ADD CONSTRAINT broadcast_court_overrides_pkey PRIMARY KEY (id);


--
-- Name: broadcast_destinations broadcast_destinations_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.broadcast_destinations
    ADD CONSTRAINT broadcast_destinations_pkey PRIMARY KEY (id);


--
-- Name: broadcast_links broadcast_links_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.broadcast_links
    ADD CONSTRAINT broadcast_links_pkey PRIMARY KEY (id);


--
-- Name: broadcast_links broadcast_links_token_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.broadcast_links
    ADD CONSTRAINT broadcast_links_token_unique UNIQUE (token);


--
-- Name: broadcast_recipients broadcast_recipients_broadcast_id_user_id_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.broadcast_recipients
    ADD CONSTRAINT broadcast_recipients_broadcast_id_user_id_unique UNIQUE (broadcast_id, user_id);


--
-- Name: broadcast_recipients broadcast_recipients_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.broadcast_recipients
    ADD CONSTRAINT broadcast_recipients_pkey PRIMARY KEY (id);


--
-- Name: broadcast_settings broadcast_settings_event_id_occurrence_id_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.broadcast_settings
    ADD CONSTRAINT broadcast_settings_event_id_occurrence_id_unique UNIQUE (event_id, occurrence_id);


--
-- Name: broadcast_settings broadcast_settings_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.broadcast_settings
    ADD CONSTRAINT broadcast_settings_pkey PRIMARY KEY (id);


--
-- Name: broadcast_team_styles broadcast_team_styles_event_team_id_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.broadcast_team_styles
    ADD CONSTRAINT broadcast_team_styles_event_team_id_unique UNIQUE (event_team_id);


--
-- Name: broadcast_team_styles broadcast_team_styles_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.broadcast_team_styles
    ADD CONSTRAINT broadcast_team_styles_pkey PRIMARY KEY (id);


--
-- Name: broadcasts broadcasts_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.broadcasts
    ADD CONSTRAINT broadcasts_pkey PRIMARY KEY (id);


--
-- Name: cache_locks cache_locks_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.cache_locks
    ADD CONSTRAINT cache_locks_pkey PRIMARY KEY (key);


--
-- Name: cache cache_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.cache
    ADD CONSTRAINT cache_pkey PRIMARY KEY (key);


--
-- Name: channel_bind_requests channel_bind_requests_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.channel_bind_requests
    ADD CONSTRAINT channel_bind_requests_pkey PRIMARY KEY (id);


--
-- Name: channel_bind_requests channel_bind_requests_token_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.channel_bind_requests
    ADD CONSTRAINT channel_bind_requests_token_unique UNIQUE (token);


--
-- Name: channel_publish_logs channel_publish_logs_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.channel_publish_logs
    ADD CONSTRAINT channel_publish_logs_pkey PRIMARY KEY (id);


--
-- Name: cities cities_geoname_id_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.cities
    ADD CONSTRAINT cities_geoname_id_unique UNIQUE (geoname_id);


--
-- Name: cities cities_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.cities
    ADD CONSTRAINT cities_pkey PRIMARY KEY (id);


--
-- Name: city_additions city_additions_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.city_additions
    ADD CONSTRAINT city_additions_pkey PRIMARY KEY (id);


--
-- Name: city_aliases city_aliases_city_id_alias_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.city_aliases
    ADD CONSTRAINT city_aliases_city_id_alias_unique UNIQUE (city_id, alias);


--
-- Name: city_aliases city_aliases_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.city_aliases
    ADD CONSTRAINT city_aliases_pkey PRIMARY KEY (id);


--
-- Name: club_organizer_trust club_organizer_trust_location_id_organizer_id_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.club_organizer_trust
    ADD CONSTRAINT club_organizer_trust_location_id_organizer_id_unique UNIQUE (location_id, organizer_id);


--
-- Name: club_organizer_trust club_organizer_trust_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.club_organizer_trust
    ADD CONSTRAINT club_organizer_trust_pkey PRIMARY KEY (id);


--
-- Name: countries countries_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.countries
    ADD CONSTRAINT countries_pkey PRIMARY KEY (code);


--
-- Name: coupon_templates coupon_templates_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.coupon_templates
    ADD CONSTRAINT coupon_templates_pkey PRIMARY KEY (id);


--
-- Name: coupons coupons_code_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.coupons
    ADD CONSTRAINT coupons_code_unique UNIQUE (code);


--
-- Name: coupons coupons_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.coupons
    ADD CONSTRAINT coupons_pkey PRIMARY KEY (id);


--
-- Name: court_bookings court_bookings_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.court_bookings
    ADD CONSTRAINT court_bookings_pkey PRIMARY KEY (id);


--
-- Name: court_price_rules court_price_rules_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.court_price_rules
    ADD CONSTRAINT court_price_rules_pkey PRIMARY KEY (id);


--
-- Name: device_tokens device_tokens_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.device_tokens
    ADD CONSTRAINT device_tokens_pkey PRIMARY KEY (id);


--
-- Name: device_tokens device_tokens_token_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.device_tokens
    ADD CONSTRAINT device_tokens_token_unique UNIQUE (token);


--
-- Name: device_tokens device_tokens_user_id_platform_token_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.device_tokens
    ADD CONSTRAINT device_tokens_user_id_platform_token_unique UNIQUE (user_id, platform, token);


--
-- Name: event_jersey_numbers ejn_event_user_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_jersey_numbers
    ADD CONSTRAINT ejn_event_user_unique UNIQUE (event_id, user_id);


--
-- Name: event_occurrence_trainers eo_trainers_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_occurrence_trainers
    ADD CONSTRAINT eo_trainers_unique UNIQUE (occurrence_id, user_id);


--
-- Name: event_registration_group_invites ergi_event_group_user_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_registration_group_invites
    ADD CONSTRAINT ergi_event_group_user_unique UNIQUE (event_id, group_key, to_user_id);


--
-- Name: event_channel_messages event_channel_messages_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_channel_messages
    ADD CONSTRAINT event_channel_messages_pkey PRIMARY KEY (id);


--
-- Name: event_courts event_courts_channel_key_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_courts
    ADD CONSTRAINT event_courts_channel_key_unique UNIQUE (channel_key);


--
-- Name: event_courts event_courts_event_id_occurrence_id_name_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_courts
    ADD CONSTRAINT event_courts_event_id_occurrence_id_name_unique UNIQUE (event_id, occurrence_id, name);


--
-- Name: event_courts event_courts_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_courts
    ADD CONSTRAINT event_courts_pkey PRIMARY KEY (id);


--
-- Name: event_drafts event_drafts_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_drafts
    ADD CONSTRAINT event_drafts_pkey PRIMARY KEY (id);


--
-- Name: event_game_settings event_game_settings_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_game_settings
    ADD CONSTRAINT event_game_settings_pkey PRIMARY KEY (id);


--
-- Name: event_jersey_numbers event_jersey_numbers_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_jersey_numbers
    ADD CONSTRAINT event_jersey_numbers_pkey PRIMARY KEY (id);


--
-- Name: event_likes event_likes_occurrence_user_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_likes
    ADD CONSTRAINT event_likes_occurrence_user_unique UNIQUE (occurrence_id, user_id);


--
-- Name: event_likes event_likes_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_likes
    ADD CONSTRAINT event_likes_pkey PRIMARY KEY (id);


--
-- Name: event_notification_channels event_notification_channels_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_notification_channels
    ADD CONSTRAINT event_notification_channels_pkey PRIMARY KEY (id);


--
-- Name: event_occurrence_game_settings event_occurrence_game_settings_occurrence_id_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_occurrence_game_settings
    ADD CONSTRAINT event_occurrence_game_settings_occurrence_id_unique UNIQUE (occurrence_id);


--
-- Name: event_occurrence_game_settings event_occurrence_game_settings_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_occurrence_game_settings
    ADD CONSTRAINT event_occurrence_game_settings_pkey PRIMARY KEY (id);


--
-- Name: event_occurrence_quorum_log event_occurrence_quorum_log_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_occurrence_quorum_log
    ADD CONSTRAINT event_occurrence_quorum_log_pkey PRIMARY KEY (id);


--
-- Name: event_occurrence_stats event_occurrence_stats_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_occurrence_stats
    ADD CONSTRAINT event_occurrence_stats_pkey PRIMARY KEY (occurrence_id);


--
-- Name: event_occurrence_trainers event_occurrence_trainers_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_occurrence_trainers
    ADD CONSTRAINT event_occurrence_trainers_pkey PRIMARY KEY (id);


--
-- Name: event_occurrences event_occurrences_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_occurrences
    ADD CONSTRAINT event_occurrences_pkey PRIMARY KEY (id);


--
-- Name: event_occurrences event_occurrences_uniq_key_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_occurrences
    ADD CONSTRAINT event_occurrences_uniq_key_unique UNIQUE (uniq_key);


--
-- Name: event_private_accesses event_private_accesses_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_private_accesses
    ADD CONSTRAINT event_private_accesses_pkey PRIMARY KEY (id);


--
-- Name: event_private_accesses event_private_accesses_user_id_event_id_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_private_accesses
    ADD CONSTRAINT event_private_accesses_user_id_event_id_unique UNIQUE (user_id, event_id);


--
-- Name: event_registration_group_invites event_registration_group_invites_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_registration_group_invites
    ADD CONSTRAINT event_registration_group_invites_pkey PRIMARY KEY (id);


--
-- Name: event_registration_logs event_registration_logs_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_registration_logs
    ADD CONSTRAINT event_registration_logs_pkey PRIMARY KEY (id);


--
-- Name: event_registrations event_registrations_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_registrations
    ADD CONSTRAINT event_registrations_pkey PRIMARY KEY (id);


--
-- Name: event_role_slots event_role_slots_event_id_role_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_role_slots
    ADD CONSTRAINT event_role_slots_event_id_role_unique UNIQUE (event_id, role);


--
-- Name: event_role_slots event_role_slots_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_role_slots
    ADD CONSTRAINT event_role_slots_pkey PRIMARY KEY (id);


--
-- Name: event_team_applications event_team_applications_event_team_id_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_team_applications
    ADD CONSTRAINT event_team_applications_event_team_id_unique UNIQUE (event_team_id);


--
-- Name: event_team_applications event_team_applications_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_team_applications
    ADD CONSTRAINT event_team_applications_pkey PRIMARY KEY (id);


--
-- Name: event_team_invites event_team_invites_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_team_invites
    ADD CONSTRAINT event_team_invites_pkey PRIMARY KEY (id);


--
-- Name: event_team_invites event_team_invites_token_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_team_invites
    ADD CONSTRAINT event_team_invites_token_unique UNIQUE (token);


--
-- Name: event_team_member_audits event_team_member_audits_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_team_member_audits
    ADD CONSTRAINT event_team_member_audits_pkey PRIMARY KEY (id);


--
-- Name: event_team_members event_team_members_event_team_id_user_id_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_team_members
    ADD CONSTRAINT event_team_members_event_team_id_user_id_unique UNIQUE (event_team_id, user_id);


--
-- Name: event_team_members event_team_members_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_team_members
    ADD CONSTRAINT event_team_members_pkey PRIMARY KEY (id);


--
-- Name: event_teams event_teams_confirmation_token_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_teams
    ADD CONSTRAINT event_teams_confirmation_token_unique UNIQUE (confirmation_token);


--
-- Name: event_teams event_teams_event_id_occurrence_name_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_teams
    ADD CONSTRAINT event_teams_event_id_occurrence_name_unique UNIQUE (event_id, occurrence_id, name);


--
-- Name: event_teams event_teams_invite_code_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_teams
    ADD CONSTRAINT event_teams_invite_code_unique UNIQUE (invite_code);


--
-- Name: event_teams event_teams_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_teams
    ADD CONSTRAINT event_teams_pkey PRIMARY KEY (id);


--
-- Name: event_templates event_templates_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_templates
    ADD CONSTRAINT event_templates_pkey PRIMARY KEY (id);


--
-- Name: event_tournament_settings event_tournament_settings_event_id_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_tournament_settings
    ADD CONSTRAINT event_tournament_settings_event_id_unique UNIQUE (event_id);


--
-- Name: event_tournament_settings event_tournament_settings_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_tournament_settings
    ADD CONSTRAINT event_tournament_settings_pkey PRIMARY KEY (id);


--
-- Name: event_trainer_rates event_trainer_rates_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_trainer_rates
    ADD CONSTRAINT event_trainer_rates_pkey PRIMARY KEY (id);


--
-- Name: event_trainers event_trainers_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_trainers
    ADD CONSTRAINT event_trainers_pkey PRIMARY KEY (id);


--
-- Name: events events_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.events
    ADD CONSTRAINT events_pkey PRIMARY KEY (id);


--
-- Name: events events_public_token_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.events
    ADD CONSTRAINT events_public_token_unique UNIQUE (public_token);


--
-- Name: failed_jobs failed_jobs_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.failed_jobs
    ADD CONSTRAINT failed_jobs_pkey PRIMARY KEY (id);


--
-- Name: failed_jobs failed_jobs_uuid_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.failed_jobs
    ADD CONSTRAINT failed_jobs_uuid_unique UNIQUE (uuid);


--
-- Name: friendships friendships_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.friendships
    ADD CONSTRAINT friendships_pkey PRIMARY KEY (id);


--
-- Name: friendships friendships_user_id_friend_id_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.friendships
    ADD CONSTRAINT friendships_user_id_friend_id_unique UNIQUE (user_id, friend_id);


--
-- Name: job_batches job_batches_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.job_batches
    ADD CONSTRAINT job_batches_pkey PRIMARY KEY (id);


--
-- Name: jobs jobs_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.jobs
    ADD CONSTRAINT jobs_pkey PRIMARY KEY (id);


--
-- Name: king_beach_standings king_beach_standings_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.king_beach_standings
    ADD CONSTRAINT king_beach_standings_pkey PRIMARY KEY (id);


--
-- Name: king_beach_standings king_beach_standings_stage_id_group_id_user_id_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.king_beach_standings
    ADD CONSTRAINT king_beach_standings_stage_id_group_id_user_id_unique UNIQUE (stage_id, group_id, user_id);


--
-- Name: king_of_court_events king_of_court_events_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.king_of_court_events
    ADD CONSTRAINT king_of_court_events_pkey PRIMARY KEY (id);


--
-- Name: leagues leagues_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.leagues
    ADD CONSTRAINT leagues_pkey PRIMARY KEY (id);


--
-- Name: leagues leagues_slug_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.leagues
    ADD CONSTRAINT leagues_slug_unique UNIQUE (slug);


--
-- Name: level_scale_changes level_scale_changes_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.level_scale_changes
    ADD CONSTRAINT level_scale_changes_pkey PRIMARY KEY (id);


--
-- Name: level_scale_items level_scale_items_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.level_scale_items
    ADD CONSTRAINT level_scale_items_pkey PRIMARY KEY (id);


--
-- Name: level_scale_items level_scale_items_scale_id_rating_from_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.level_scale_items
    ADD CONSTRAINT level_scale_items_scale_id_rating_from_unique UNIQUE (scale_id, rating_from);


--
-- Name: level_scale_regions level_scale_regions_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.level_scale_regions
    ADD CONSTRAINT level_scale_regions_pkey PRIMARY KEY (id);


--
-- Name: level_scales level_scales_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.level_scales
    ADD CONSTRAINT level_scales_pkey PRIMARY KEY (id);


--
-- Name: level_schemes level_schemes_owner_type_owner_id_level_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.level_schemes
    ADD CONSTRAINT level_schemes_owner_type_owner_id_level_unique UNIQUE (owner_type, owner_id, level);


--
-- Name: level_schemes level_schemes_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.level_schemes
    ADD CONSTRAINT level_schemes_pkey PRIMARY KEY (id);


--
-- Name: level_test_results level_test_results_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.level_test_results
    ADD CONSTRAINT level_test_results_pkey PRIMARY KEY (id);


--
-- Name: location_courts location_courts_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.location_courts
    ADD CONSTRAINT location_courts_pkey PRIMARY KEY (id);


--
-- Name: location_directions location_directions_location_id_direction_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.location_directions
    ADD CONSTRAINT location_directions_location_id_direction_unique UNIQUE (location_id, direction);


--
-- Name: location_directions location_directions_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.location_directions
    ADD CONSTRAINT location_directions_pkey PRIMARY KEY (id);


--
-- Name: location_working_hours location_working_hours_direction_id_day_of_week_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.location_working_hours
    ADD CONSTRAINT location_working_hours_direction_id_day_of_week_unique UNIQUE (direction_id, day_of_week);


--
-- Name: location_working_hours location_working_hours_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.location_working_hours
    ADD CONSTRAINT location_working_hours_pkey PRIMARY KEY (id);


--
-- Name: locations locations_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.locations
    ADD CONSTRAINT locations_pkey PRIMARY KEY (id);


--
-- Name: match_action_log match_action_log_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.match_action_log
    ADD CONSTRAINT match_action_log_pkey PRIMARY KEY (id);


--
-- Name: match_lineup_events match_lineup_events_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.match_lineup_events
    ADD CONSTRAINT match_lineup_events_pkey PRIMARY KEY (id);


--
-- Name: match_player_stats match_player_stats_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.match_player_stats
    ADD CONSTRAINT match_player_stats_pkey PRIMARY KEY (id);


--
-- Name: match_rally_events match_rally_events_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.match_rally_events
    ADD CONSTRAINT match_rally_events_pkey PRIMARY KEY (id);


--
-- Name: match_serve_firsts match_serve_firsts_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.match_serve_firsts
    ADD CONSTRAINT match_serve_firsts_pkey PRIMARY KEY (id);


--
-- Name: match_serve_marks match_serve_marks_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.match_serve_marks
    ADD CONSTRAINT match_serve_marks_pkey PRIMARY KEY (id);


--
-- Name: match_set_lineups match_set_lineups_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.match_set_lineups
    ADD CONSTRAINT match_set_lineups_pkey PRIMARY KEY (id);


--
-- Name: match_set_starts match_set_starts_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.match_set_starts
    ADD CONSTRAINT match_set_starts_pkey PRIMARY KEY (id);


--
-- Name: max_bindings max_bindings_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.max_bindings
    ADD CONSTRAINT max_bindings_pkey PRIMARY KEY (id);


--
-- Name: max_bindings max_bindings_token_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.max_bindings
    ADD CONSTRAINT max_bindings_token_unique UNIQUE (token);


--
-- Name: max_login_attempts max_login_attempts_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.max_login_attempts
    ADD CONSTRAINT max_login_attempts_pkey PRIMARY KEY (id);


--
-- Name: max_login_attempts max_login_attempts_public_id_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.max_login_attempts
    ADD CONSTRAINT max_login_attempts_public_id_unique UNIQUE (public_id);


--
-- Name: max_login_attempts max_login_attempts_secret_hash_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.max_login_attempts
    ADD CONSTRAINT max_login_attempts_secret_hash_unique UNIQUE (secret_hash);


--
-- Name: media media_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.media
    ADD CONSTRAINT media_pkey PRIMARY KEY (id);


--
-- Name: media media_uuid_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.media
    ADD CONSTRAINT media_uuid_unique UNIQUE (uuid);


--
-- Name: migrations migrations_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.migrations
    ADD CONSTRAINT migrations_pkey PRIMARY KEY (id);


--
-- Name: match_lineup_events mle_match_seq_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.match_lineup_events
    ADD CONSTRAINT mle_match_seq_unique UNIQUE (match_id, seq);


--
-- Name: match_player_stats mps_match_set_user_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.match_player_stats
    ADD CONSTRAINT mps_match_set_user_unique UNIQUE (match_id, set_number, user_id);


--
-- Name: match_rally_events mre_match_seq_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.match_rally_events
    ADD CONSTRAINT mre_match_seq_unique UNIQUE (match_id, seq);


--
-- Name: match_rally_events mre_match_set_team_point_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.match_rally_events
    ADD CONSTRAINT mre_match_set_team_point_unique UNIQUE (match_id, set_number, team_id, team_point_number);


--
-- Name: match_serve_firsts msf_match_set_team_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.match_serve_firsts
    ADD CONSTRAINT msf_match_set_team_unique UNIQUE (match_id, set_number, team_id);


--
-- Name: match_set_lineups msl_player_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.match_set_lineups
    ADD CONSTRAINT msl_player_unique UNIQUE (match_id, set_number, team_id, user_id);


--
-- Name: match_serve_marks msm_match_set_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.match_serve_marks
    ADD CONSTRAINT msm_match_set_unique UNIQUE (match_id, set_number);


--
-- Name: match_set_starts mss_match_set_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.match_set_starts
    ADD CONSTRAINT mss_match_set_unique UNIQUE (match_id, set_number);


--
-- Name: notification_deliveries notification_deliveries_dedupe_key_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.notification_deliveries
    ADD CONSTRAINT notification_deliveries_dedupe_key_unique UNIQUE (dedupe_key);


--
-- Name: notification_deliveries notification_deliveries_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.notification_deliveries
    ADD CONSTRAINT notification_deliveries_pkey PRIMARY KEY (id);


--
-- Name: notification_templates notification_templates_code_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.notification_templates
    ADD CONSTRAINT notification_templates_code_unique UNIQUE (code);


--
-- Name: notification_templates notification_templates_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.notification_templates
    ADD CONSTRAINT notification_templates_pkey PRIMARY KEY (id);


--
-- Name: notifications notifications_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.notifications
    ADD CONSTRAINT notifications_pkey PRIMARY KEY (id);


--
-- Name: occurrence_waitlist occurrence_waitlist_occurrence_id_user_id_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.occurrence_waitlist
    ADD CONSTRAINT occurrence_waitlist_occurrence_id_user_id_unique UNIQUE (occurrence_id, user_id);


--
-- Name: occurrence_waitlist occurrence_waitlist_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.occurrence_waitlist
    ADD CONSTRAINT occurrence_waitlist_pkey PRIMARY KEY (id);


--
-- Name: organizer_minor_approvals organizer_minor_approvals_organizer_id_user_id_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.organizer_minor_approvals
    ADD CONSTRAINT organizer_minor_approvals_organizer_id_user_id_unique UNIQUE (organizer_id, user_id);


--
-- Name: organizer_minor_approvals organizer_minor_approvals_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.organizer_minor_approvals
    ADD CONSTRAINT organizer_minor_approvals_pkey PRIMARY KEY (id);


--
-- Name: organizer_minor_level_asks organizer_minor_level_asks_organizer_id_user_id_direction_uniqu; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.organizer_minor_level_asks
    ADD CONSTRAINT organizer_minor_level_asks_organizer_id_user_id_direction_uniqu UNIQUE (organizer_id, user_id, direction);


--
-- Name: organizer_minor_level_asks organizer_minor_level_asks_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.organizer_minor_level_asks
    ADD CONSTRAINT organizer_minor_level_asks_pkey PRIMARY KEY (id);


--
-- Name: organizer_requests organizer_requests_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.organizer_requests
    ADD CONSTRAINT organizer_requests_pkey PRIMARY KEY (id);


--
-- Name: organizer_requests organizer_requests_user_id_status_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.organizer_requests
    ADD CONSTRAINT organizer_requests_user_id_status_unique UNIQUE (user_id, status);


--
-- Name: organizer_staff organizer_staff_organizer_id_staff_user_id_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.organizer_staff
    ADD CONSTRAINT organizer_staff_organizer_id_staff_user_id_unique UNIQUE (organizer_id, staff_user_id);


--
-- Name: organizer_staff organizer_staff_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.organizer_staff
    ADD CONSTRAINT organizer_staff_pkey PRIMARY KEY (id);


--
-- Name: organizer_subscriptions organizer_subscriptions_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.organizer_subscriptions
    ADD CONSTRAINT organizer_subscriptions_pkey PRIMARY KEY (id);


--
-- Name: organizer_widgets organizer_widgets_api_key_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.organizer_widgets
    ADD CONSTRAINT organizer_widgets_api_key_unique UNIQUE (api_key);


--
-- Name: organizer_widgets organizer_widgets_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.organizer_widgets
    ADD CONSTRAINT organizer_widgets_pkey PRIMARY KEY (id);


--
-- Name: page_view_totals page_view_totals_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.page_view_totals
    ADD CONSTRAINT page_view_totals_pkey PRIMARY KEY (entity_type, entity_id);


--
-- Name: page_views page_views_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.page_views
    ADD CONSTRAINT page_views_pkey PRIMARY KEY (id);


--
-- Name: password_reset_tokens password_reset_tokens_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.password_reset_tokens
    ADD CONSTRAINT password_reset_tokens_pkey PRIMARY KEY (email);


--
-- Name: payment_late_marks payment_late_marks_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.payment_late_marks
    ADD CONSTRAINT payment_late_marks_pkey PRIMARY KEY (id);


--
-- Name: payment_settings payment_settings_organizer_id_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.payment_settings
    ADD CONSTRAINT payment_settings_organizer_id_unique UNIQUE (organizer_id);


--
-- Name: payment_settings payment_settings_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.payment_settings
    ADD CONSTRAINT payment_settings_pkey PRIMARY KEY (id);


--
-- Name: payments payments_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.payments
    ADD CONSTRAINT payments_pkey PRIMARY KEY (id);


--
-- Name: payments payments_yoomoney_payment_id_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.payments
    ADD CONSTRAINT payments_yoomoney_payment_id_unique UNIQUE (yoomoney_payment_id);


--
-- Name: personal_access_tokens personal_access_tokens_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.personal_access_tokens
    ADD CONSTRAINT personal_access_tokens_pkey PRIMARY KEY (id);


--
-- Name: personal_access_tokens personal_access_tokens_token_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.personal_access_tokens
    ADD CONSTRAINT personal_access_tokens_token_unique UNIQUE (token);


--
-- Name: platform_payment_settings platform_payment_settings_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.platform_payment_settings
    ADD CONSTRAINT platform_payment_settings_pkey PRIMARY KEY (id);


--
-- Name: player_career_stats player_career_stats_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.player_career_stats
    ADD CONSTRAINT player_career_stats_pkey PRIMARY KEY (id);


--
-- Name: player_career_stats player_career_stats_user_id_direction_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.player_career_stats
    ADD CONSTRAINT player_career_stats_user_id_direction_unique UNIQUE (user_id, direction);


--
-- Name: player_follows player_follows_follower_user_id_followed_user_id_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.player_follows
    ADD CONSTRAINT player_follows_follower_user_id_followed_user_id_unique UNIQUE (follower_user_id, followed_user_id);


--
-- Name: player_follows player_follows_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.player_follows
    ADD CONSTRAINT player_follows_pkey PRIMARY KEY (id);


--
-- Name: player_opponent_stats player_opponent_stats_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.player_opponent_stats
    ADD CONSTRAINT player_opponent_stats_pkey PRIMARY KEY (id);


--
-- Name: player_opponent_stats player_opponent_stats_user_id_opponent_id_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.player_opponent_stats
    ADD CONSTRAINT player_opponent_stats_user_id_opponent_id_unique UNIQUE (user_id, opponent_id);


--
-- Name: player_pair_stats player_pair_stats_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.player_pair_stats
    ADD CONSTRAINT player_pair_stats_pkey PRIMARY KEY (id);


--
-- Name: player_pair_stats player_pair_stats_player1_id_player2_id_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.player_pair_stats
    ADD CONSTRAINT player_pair_stats_player1_id_player2_id_unique UNIQUE (player1_id, player2_id);


--
-- Name: player_rating_adjustments player_rating_adjustments_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.player_rating_adjustments
    ADD CONSTRAINT player_rating_adjustments_pkey PRIMARY KEY (id);


--
-- Name: player_rating_anchors player_rating_anchors_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.player_rating_anchors
    ADD CONSTRAINT player_rating_anchors_pkey PRIMARY KEY (id);


--
-- Name: player_rating_history player_rating_history_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.player_rating_history
    ADD CONSTRAINT player_rating_history_pkey PRIMARY KEY (id);


--
-- Name: player_rating_recalc player_rating_recalc_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.player_rating_recalc
    ADD CONSTRAINT player_rating_recalc_pkey PRIMARY KEY (id);


--
-- Name: player_rating_recalc player_rating_recalc_user_id_direction_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.player_rating_recalc
    ADD CONSTRAINT player_rating_recalc_user_id_direction_unique UNIQUE (user_id, direction);


--
-- Name: player_rating_recalcs player_rating_recalcs_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.player_rating_recalcs
    ADD CONSTRAINT player_rating_recalcs_pkey PRIMARY KEY (id);


--
-- Name: player_rating_snapshots player_rating_snapshots_batch_user_id_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.player_rating_snapshots
    ADD CONSTRAINT player_rating_snapshots_batch_user_id_unique UNIQUE (batch, user_id);


--
-- Name: player_rating_snapshots player_rating_snapshots_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.player_rating_snapshots
    ADD CONSTRAINT player_rating_snapshots_pkey PRIMARY KEY (id);


--
-- Name: player_rating_table_snapshots player_rating_table_snapshots_batch_table_name_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.player_rating_table_snapshots
    ADD CONSTRAINT player_rating_table_snapshots_batch_table_name_unique UNIQUE (batch, table_name);


--
-- Name: player_rating_table_snapshots player_rating_table_snapshots_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.player_rating_table_snapshots
    ADD CONSTRAINT player_rating_table_snapshots_pkey PRIMARY KEY (id);


--
-- Name: player_tournament_stats player_tournament_stats_event_id_user_id_team_id_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.player_tournament_stats
    ADD CONSTRAINT player_tournament_stats_event_id_user_id_team_id_unique UNIQUE (event_id, user_id, team_id);


--
-- Name: player_tournament_stats player_tournament_stats_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.player_tournament_stats
    ADD CONSTRAINT player_tournament_stats_pkey PRIMARY KEY (id);


--
-- Name: premium_auto_bookings premium_auto_bookings_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.premium_auto_bookings
    ADD CONSTRAINT premium_auto_bookings_pkey PRIMARY KEY (id);


--
-- Name: premium_auto_bookings premium_auto_bookings_user_id_event_id_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.premium_auto_bookings
    ADD CONSTRAINT premium_auto_bookings_user_id_event_id_unique UNIQUE (user_id, event_id);


--
-- Name: premium_subscriptions premium_subscriptions_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.premium_subscriptions
    ADD CONSTRAINT premium_subscriptions_pkey PRIMARY KEY (id);


--
-- Name: profile_visits profile_visits_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.profile_visits
    ADD CONSTRAINT profile_visits_pkey PRIMARY KEY (id);


--
-- Name: promotion_history promotion_history_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.promotion_history
    ADD CONSTRAINT promotion_history_pkey PRIMARY KEY (id);


--
-- Name: rental_clients rental_clients_owner_id_phone_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.rental_clients
    ADD CONSTRAINT rental_clients_owner_id_phone_unique UNIQUE (owner_id, phone);


--
-- Name: rental_clients rental_clients_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.rental_clients
    ADD CONSTRAINT rental_clients_pkey PRIMARY KEY (id);


--
-- Name: rental_widgets rental_widgets_api_key_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.rental_widgets
    ADD CONSTRAINT rental_widgets_api_key_unique UNIQUE (api_key);


--
-- Name: rental_widgets rental_widgets_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.rental_widgets
    ADD CONSTRAINT rental_widgets_pkey PRIMARY KEY (id);


--
-- Name: rental_widgets rental_widgets_user_id_kind_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.rental_widgets
    ADD CONSTRAINT rental_widgets_user_id_kind_unique UNIQUE (user_id, kind);


--
-- Name: school_trainer_rates school_trainer_rates_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.school_trainer_rates
    ADD CONSTRAINT school_trainer_rates_pkey PRIMARY KEY (id);


--
-- Name: school_trainers school_trainers_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.school_trainers
    ADD CONSTRAINT school_trainers_pkey PRIMARY KEY (id);


--
-- Name: sessions sessions_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.sessions
    ADD CONSTRAINT sessions_pkey PRIMARY KEY (id);


--
-- Name: staff_logs staff_logs_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.staff_logs
    ADD CONSTRAINT staff_logs_pkey PRIMARY KEY (id);


--
-- Name: subscription_auto_bookings subscription_auto_bookings_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.subscription_auto_bookings
    ADD CONSTRAINT subscription_auto_bookings_pkey PRIMARY KEY (id);


--
-- Name: subscription_auto_bookings subscription_auto_bookings_subscription_id_event_id_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.subscription_auto_bookings
    ADD CONSTRAINT subscription_auto_bookings_subscription_id_event_id_unique UNIQUE (subscription_id, event_id);


--
-- Name: subscription_coupon_logs subscription_coupon_logs_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.subscription_coupon_logs
    ADD CONSTRAINT subscription_coupon_logs_pkey PRIMARY KEY (id);


--
-- Name: subscription_templates subscription_templates_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.subscription_templates
    ADD CONSTRAINT subscription_templates_pkey PRIMARY KEY (id);


--
-- Name: subscription_usages subscription_usages_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.subscription_usages
    ADD CONSTRAINT subscription_usages_pkey PRIMARY KEY (id);


--
-- Name: subscriptions subscriptions_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.subscriptions
    ADD CONSTRAINT subscriptions_pkey PRIMARY KEY (id);


--
-- Name: team_substitutions team_substitutions_occurrence_id_team_id_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.team_substitutions
    ADD CONSTRAINT team_substitutions_occurrence_id_team_id_unique UNIQUE (occurrence_id, team_id);


--
-- Name: team_substitutions team_substitutions_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.team_substitutions
    ADD CONSTRAINT team_substitutions_pkey PRIMARY KEY (id);


--
-- Name: telegram_notify_bindings telegram_notify_bindings_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.telegram_notify_bindings
    ADD CONSTRAINT telegram_notify_bindings_pkey PRIMARY KEY (id);


--
-- Name: telegram_notify_bindings telegram_notify_bindings_token_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.telegram_notify_bindings
    ADD CONSTRAINT telegram_notify_bindings_token_unique UNIQUE (token);


--
-- Name: tournament_group_teams tournament_group_teams_group_id_team_id_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tournament_group_teams
    ADD CONSTRAINT tournament_group_teams_group_id_team_id_unique UNIQUE (group_id, team_id);


--
-- Name: tournament_group_teams tournament_group_teams_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tournament_group_teams
    ADD CONSTRAINT tournament_group_teams_pkey PRIMARY KEY (id);


--
-- Name: tournament_groups tournament_groups_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tournament_groups
    ADD CONSTRAINT tournament_groups_pkey PRIMARY KEY (id);


--
-- Name: tournament_league_teams tournament_league_teams_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tournament_league_teams
    ADD CONSTRAINT tournament_league_teams_pkey PRIMARY KEY (id);


--
-- Name: tournament_leagues tournament_leagues_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tournament_leagues
    ADD CONSTRAINT tournament_leagues_pkey PRIMARY KEY (id);


--
-- Name: tournament_matches tournament_matches_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tournament_matches
    ADD CONSTRAINT tournament_matches_pkey PRIMARY KEY (id);


--
-- Name: tournament_season_events tournament_season_events_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tournament_season_events
    ADD CONSTRAINT tournament_season_events_pkey PRIMARY KEY (id);


--
-- Name: tournament_season_stats tournament_season_stats_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tournament_season_stats
    ADD CONSTRAINT tournament_season_stats_pkey PRIMARY KEY (id);


--
-- Name: tournament_season_stats tournament_season_stats_season_id_league_id_user_id_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tournament_season_stats
    ADD CONSTRAINT tournament_season_stats_season_id_league_id_user_id_unique UNIQUE (season_id, league_id, user_id);


--
-- Name: tournament_seasons tournament_seasons_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tournament_seasons
    ADD CONSTRAINT tournament_seasons_pkey PRIMARY KEY (id);


--
-- Name: tournament_seasons tournament_seasons_slug_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tournament_seasons
    ADD CONSTRAINT tournament_seasons_slug_unique UNIQUE (slug);


--
-- Name: tournament_stages tournament_stages_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tournament_stages
    ADD CONSTRAINT tournament_stages_pkey PRIMARY KEY (id);


--
-- Name: tournament_standings tournament_standings_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tournament_standings
    ADD CONSTRAINT tournament_standings_pkey PRIMARY KEY (id);


--
-- Name: tournament_standings tournament_standings_stage_id_group_id_team_id_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tournament_standings
    ADD CONSTRAINT tournament_standings_stage_id_group_id_team_id_unique UNIQUE (stage_id, group_id, team_id);


--
-- Name: tournament_tiebreaker_sets tournament_tiebreaker_sets_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tournament_tiebreaker_sets
    ADD CONSTRAINT tournament_tiebreaker_sets_pkey PRIMARY KEY (id);


--
-- Name: tournament_tiebreakers tournament_tiebreakers_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tournament_tiebreakers
    ADD CONSTRAINT tournament_tiebreakers_pkey PRIMARY KEY (id);


--
-- Name: tournament_tiebreakers tournament_tiebreakers_stage_id_group_id_team_a_id_team_b_id_un; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tournament_tiebreakers
    ADD CONSTRAINT tournament_tiebreakers_stage_id_group_id_team_a_id_team_b_id_un UNIQUE (stage_id, group_id, team_a_id, team_b_id);


--
-- Name: trainer_profiles trainer_profiles_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.trainer_profiles
    ADD CONSTRAINT trainer_profiles_pkey PRIMARY KEY (id);


--
-- Name: trainer_profiles trainer_profiles_user_id_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.trainer_profiles
    ADD CONSTRAINT trainer_profiles_user_id_unique UNIQUE (user_id);


--
-- Name: trainer_ratings trainer_ratings_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.trainer_ratings
    ADD CONSTRAINT trainer_ratings_pkey PRIMARY KEY (id);


--
-- Name: tournament_season_events tse_season_occurrence_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tournament_season_events
    ADD CONSTRAINT tse_season_occurrence_unique UNIQUE (season_id, occurrence_id);


--
-- Name: tournament_tiebreaker_sets tts_unique_set; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tournament_tiebreaker_sets
    ADD CONSTRAINT tts_unique_set UNIQUE (stage_id, group_id, team_ids_key);


--
-- Name: event_notification_channels uniq_event_channel_type; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_notification_channels
    ADD CONSTRAINT uniq_event_channel_type UNIQUE (event_id, channel_id, notification_type);


--
-- Name: trainer_ratings uniq_occ_trainer_rater; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.trainer_ratings
    ADD CONSTRAINT uniq_occ_trainer_rater UNIQUE (occurrence_id, trainer_user_id, rater_user_id);


--
-- Name: event_registrations uniq_occ_user; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_registrations
    ADD CONSTRAINT uniq_occ_user UNIQUE (occurrence_id, user_id);


--
-- Name: event_channel_messages uniq_occurrence_channel_type_msg; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_channel_messages
    ADD CONSTRAINT uniq_occurrence_channel_type_msg UNIQUE (occurrence_id, channel_id, notification_type);


--
-- Name: school_trainers uniq_school_trainer; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.school_trainers
    ADD CONSTRAINT uniq_school_trainer UNIQUE (school_id, user_id);


--
-- Name: user_notification_channels uniq_user_platform_chat; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.user_notification_channels
    ADD CONSTRAINT uniq_user_platform_chat UNIQUE (user_id, platform, chat_id);


--
-- Name: upcoming_block_stats upcoming_block_stats_event_id_day_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.upcoming_block_stats
    ADD CONSTRAINT upcoming_block_stats_event_id_day_unique UNIQUE (event_id, day);


--
-- Name: upcoming_block_stats upcoming_block_stats_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.upcoming_block_stats
    ADD CONSTRAINT upcoming_block_stats_pkey PRIMARY KEY (id);


--
-- Name: upcoming_dismissals upcoming_dismissals_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.upcoming_dismissals
    ADD CONSTRAINT upcoming_dismissals_pkey PRIMARY KEY (id);


--
-- Name: upcoming_dismissals upcoming_dismissals_user_id_event_id_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.upcoming_dismissals
    ADD CONSTRAINT upcoming_dismissals_user_id_event_id_unique UNIQUE (user_id, event_id);


--
-- Name: user_beach_zones user_beach_zones_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.user_beach_zones
    ADD CONSTRAINT user_beach_zones_pkey PRIMARY KEY (id);


--
-- Name: user_beach_zones user_beach_zones_user_id_zone_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.user_beach_zones
    ADD CONSTRAINT user_beach_zones_user_id_zone_unique UNIQUE (user_id, zone);


--
-- Name: user_classic_positions user_classic_positions_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.user_classic_positions
    ADD CONSTRAINT user_classic_positions_pkey PRIMARY KEY (id);


--
-- Name: user_classic_positions user_classic_positions_user_id_position_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.user_classic_positions
    ADD CONSTRAINT user_classic_positions_user_id_position_unique UNIQUE (user_id, "position");


--
-- Name: user_consents user_consents_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.user_consents
    ADD CONSTRAINT user_consents_pkey PRIMARY KEY (id);


--
-- Name: user_level_votes user_level_votes_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.user_level_votes
    ADD CONSTRAINT user_level_votes_pkey PRIMARY KEY (id);


--
-- Name: user_level_votes user_level_votes_voter_id_target_id_direction_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.user_level_votes
    ADD CONSTRAINT user_level_votes_voter_id_target_id_direction_unique UNIQUE (voter_id, target_id, direction);


--
-- Name: user_notification_channels user_notification_channels_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.user_notification_channels
    ADD CONSTRAINT user_notification_channels_pkey PRIMARY KEY (id);


--
-- Name: user_notifications user_notifications_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.user_notifications
    ADD CONSTRAINT user_notifications_pkey PRIMARY KEY (id);


--
-- Name: user_play_likes user_play_likes_liker_id_target_id_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.user_play_likes
    ADD CONSTRAINT user_play_likes_liker_id_target_id_unique UNIQUE (liker_id, target_id);


--
-- Name: user_play_likes user_play_likes_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.user_play_likes
    ADD CONSTRAINT user_play_likes_pkey PRIMARY KEY (id);


--
-- Name: user_restrictions user_restrictions_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.user_restrictions
    ADD CONSTRAINT user_restrictions_pkey PRIMARY KEY (id);


--
-- Name: user_team_members user_team_members_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.user_team_members
    ADD CONSTRAINT user_team_members_pkey PRIMARY KEY (id);


--
-- Name: user_team_members user_team_members_user_team_id_user_id_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.user_team_members
    ADD CONSTRAINT user_team_members_user_team_id_user_id_unique UNIQUE (user_team_id, user_id);


--
-- Name: user_teams user_teams_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.user_teams
    ADD CONSTRAINT user_teams_pkey PRIMARY KEY (id);


--
-- Name: users users_biometric_token_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.users
    ADD CONSTRAINT users_biometric_token_unique UNIQUE (biometric_token);


--
-- Name: users users_email_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.users
    ADD CONSTRAINT users_email_unique UNIQUE (email);


--
-- Name: users users_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.users
    ADD CONSTRAINT users_pkey PRIMARY KEY (id);


--
-- Name: virtual_wallets virtual_wallets_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.virtual_wallets
    ADD CONSTRAINT virtual_wallets_pkey PRIMARY KEY (id);


--
-- Name: virtual_wallets virtual_wallets_user_id_organizer_id_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.virtual_wallets
    ADD CONSTRAINT virtual_wallets_user_id_organizer_id_unique UNIQUE (user_id, organizer_id);


--
-- Name: virtual_wallets virtual_wallets_user_id_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.virtual_wallets
    ADD CONSTRAINT virtual_wallets_user_id_unique UNIQUE (user_id);


--
-- Name: vk_notify_bindings vk_notify_bindings_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.vk_notify_bindings
    ADD CONSTRAINT vk_notify_bindings_pkey PRIMARY KEY (id);


--
-- Name: vk_notify_bindings vk_notify_bindings_token_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.vk_notify_bindings
    ADD CONSTRAINT vk_notify_bindings_token_unique UNIQUE (token);


--
-- Name: volleyball_schools volleyball_schools_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.volleyball_schools
    ADD CONSTRAINT volleyball_schools_pkey PRIMARY KEY (id);


--
-- Name: volleyball_schools volleyball_schools_slug_unique; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.volleyball_schools
    ADD CONSTRAINT volleyball_schools_slug_unique UNIQUE (slug);


--
-- Name: wallet_transactions wallet_transactions_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.wallet_transactions
    ADD CONSTRAINT wallet_transactions_pkey PRIMARY KEY (id);


--
-- Name: account_delete_requests_user_id_status_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX account_delete_requests_user_id_status_index ON public.account_delete_requests USING btree (user_id, status);


--
-- Name: account_link_audits_linked_from_user_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX account_link_audits_linked_from_user_id_index ON public.account_link_audits USING btree (linked_from_user_id);


--
-- Name: account_link_audits_user_id_provider_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX account_link_audits_user_id_provider_index ON public.account_link_audits USING btree (user_id, provider);


--
-- Name: account_link_codes_consumed_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX account_link_codes_consumed_at_index ON public.account_link_codes USING btree (consumed_at);


--
-- Name: account_link_codes_user_id_expires_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX account_link_codes_user_id_expires_at_index ON public.account_link_codes USING btree (user_id, expires_at);


--
-- Name: account_links_user_id_provider_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX account_links_user_id_provider_index ON public.account_links USING btree (user_id, provider);


--
-- Name: activity_hr_samples_session_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX activity_hr_samples_session_id_index ON public.activity_hr_samples USING btree (session_id);


--
-- Name: activity_jump_events_session_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX activity_jump_events_session_id_index ON public.activity_jump_events USING btree (session_id);


--
-- Name: activity_sessions_user_id_started_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX activity_sessions_user_id_started_at_index ON public.activity_sessions USING btree (user_id, started_at);


--
-- Name: admin_audits_action_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX admin_audits_action_index ON public.admin_audits USING btree (action);


--
-- Name: admin_audits_actor_user_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX admin_audits_actor_user_id_index ON public.admin_audits USING btree (actor_user_id);


--
-- Name: admin_audits_admin_user_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX admin_audits_admin_user_id_index ON public.admin_audits USING btree (admin_user_id);


--
-- Name: admin_audits_target_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX admin_audits_target_id_index ON public.admin_audits USING btree (target_id);


--
-- Name: admin_audits_target_type_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX admin_audits_target_type_index ON public.admin_audits USING btree (target_type);


--
-- Name: athlete_devices_user_id_ble_identifier_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX athlete_devices_user_id_ble_identifier_index ON public.athlete_devices USING btree (user_id, ble_identifier);


--
-- Name: auth_login_events_created_at_provider_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX auth_login_events_created_at_provider_index ON public.auth_login_events USING btree (created_at, provider);


--
-- Name: broadcast_channels_organizer_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX broadcast_channels_organizer_id_index ON public.broadcast_channels USING btree (organizer_id);


--
-- Name: broadcast_destinations_court_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX broadcast_destinations_court_id_index ON public.broadcast_destinations USING btree (court_id);


--
-- Name: broadcast_recipients_status_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX broadcast_recipients_status_index ON public.broadcast_recipients USING btree (status);


--
-- Name: broadcast_recipients_user_notification_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX broadcast_recipients_user_notification_id_index ON public.broadcast_recipients USING btree (user_notification_id);


--
-- Name: broadcast_settings_event_no_occ_unique; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX broadcast_settings_event_no_occ_unique ON public.broadcast_settings USING btree (event_id) WHERE (occurrence_id IS NULL);


--
-- Name: broadcasts_created_by_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX broadcasts_created_by_index ON public.broadcasts USING btree (created_by);


--
-- Name: broadcasts_scheduled_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX broadcasts_scheduled_at_index ON public.broadcasts USING btree (scheduled_at);


--
-- Name: broadcasts_status_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX broadcasts_status_index ON public.broadcasts USING btree (status);


--
-- Name: channel_bind_requests_platform_status_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX channel_bind_requests_platform_status_index ON public.channel_bind_requests USING btree (platform, status);


--
-- Name: channel_bind_requests_user_id_platform_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX channel_bind_requests_user_id_platform_index ON public.channel_bind_requests USING btree (user_id, platform);


--
-- Name: channel_publish_logs_channel_id_created_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX channel_publish_logs_channel_id_created_at_index ON public.channel_publish_logs USING btree (channel_id, created_at);


--
-- Name: channel_publish_logs_created_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX channel_publish_logs_created_at_index ON public.channel_publish_logs USING btree (created_at);


--
-- Name: channel_publish_logs_event_id_occurrence_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX channel_publish_logs_event_id_occurrence_id_index ON public.channel_publish_logs USING btree (event_id, occurrence_id);


--
-- Name: cities_country_code_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX cities_country_code_index ON public.cities USING btree (country_code);


--
-- Name: cities_country_code_name_region_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX cities_country_code_name_region_index ON public.cities USING btree (country_code, name, region);


--
-- Name: cities_created_by_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX cities_created_by_index ON public.cities USING btree (created_by);


--
-- Name: cities_is_featured_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX cities_is_featured_index ON public.cities USING btree (is_featured);


--
-- Name: cities_population_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX cities_population_index ON public.cities USING btree (population);


--
-- Name: cities_timezone_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX cities_timezone_index ON public.cities USING btree (timezone);


--
-- Name: city_additions_city_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX city_additions_city_id_index ON public.city_additions USING btree (city_id);


--
-- Name: city_additions_user_id_created_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX city_additions_user_id_created_at_index ON public.city_additions USING btree (user_id, created_at);


--
-- Name: city_additions_user_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX city_additions_user_id_index ON public.city_additions USING btree (user_id);


--
-- Name: city_aliases_alias_norm_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX city_aliases_alias_norm_index ON public.city_aliases USING btree (alias_norm);


--
-- Name: countries_is_active_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX countries_is_active_index ON public.countries USING btree (is_active);


--
-- Name: coupon_templates_organizer_id_is_active_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX coupon_templates_organizer_id_is_active_index ON public.coupon_templates USING btree (organizer_id, is_active);


--
-- Name: coupons_code_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX coupons_code_index ON public.coupons USING btree (code);


--
-- Name: coupons_user_id_status_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX coupons_user_id_status_index ON public.coupons USING btree (user_id, status);


--
-- Name: court_bookings_court_id_starts_at_ends_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX court_bookings_court_id_starts_at_ends_at_index ON public.court_bookings USING btree (court_id, starts_at, ends_at);


--
-- Name: court_bookings_order_token_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX court_bookings_order_token_index ON public.court_bookings USING btree (order_token);


--
-- Name: court_bookings_user_id_status_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX court_bookings_user_id_status_index ON public.court_bookings USING btree (user_id, status);


--
-- Name: device_tokens_user_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX device_tokens_user_id_index ON public.device_tokens USING btree (user_id);


--
-- Name: ecm_event_occ_type_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX ecm_event_occ_type_idx ON public.event_channel_messages USING btree (event_id, occurrence_id, notification_type);


--
-- Name: eo_trainers_occ_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX eo_trainers_occ_idx ON public.event_occurrence_trainers USING btree (occurrence_id);


--
-- Name: eo_trainers_user_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX eo_trainers_user_idx ON public.event_occurrence_trainers USING btree (user_id);


--
-- Name: er_event_cancelled_at_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX er_event_cancelled_at_idx ON public.event_registrations USING btree (event_id, cancelled_at);


--
-- Name: event_courts_event_name_no_occ_unique; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX event_courts_event_name_no_occ_unique ON public.event_courts USING btree (event_id, name) WHERE (occurrence_id IS NULL);


--
-- Name: event_drafts_user_updated_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX event_drafts_user_updated_idx ON public.event_drafts USING btree (user_id, updated_at);


--
-- Name: event_game_settings_gender_policy_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX event_game_settings_gender_policy_index ON public.event_game_settings USING btree (gender_policy);


--
-- Name: event_game_settings_subtype_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX event_game_settings_subtype_index ON public.event_game_settings USING btree (subtype);


--
-- Name: event_notification_channels_event_id_notification_type_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX event_notification_channels_event_id_notification_type_index ON public.event_notification_channels USING btree (event_id, notification_type);


--
-- Name: event_occurrence_game_settings_gender_policy_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX event_occurrence_game_settings_gender_policy_index ON public.event_occurrence_game_settings USING btree (gender_policy);


--
-- Name: event_occurrence_game_settings_subtype_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX event_occurrence_game_settings_subtype_index ON public.event_occurrence_game_settings USING btree (subtype);


--
-- Name: event_occurrence_quorum_log_occurrence_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX event_occurrence_quorum_log_occurrence_id_index ON public.event_occurrence_quorum_log USING btree (occurrence_id);


--
-- Name: event_occurrences_event_id_starts_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX event_occurrences_event_id_starts_at_index ON public.event_occurrences USING btree (event_id, starts_at);


--
-- Name: event_occurrences_event_uniq; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX event_occurrences_event_uniq ON public.event_occurrences USING btree (event_id, uniq_key);


--
-- Name: event_occurrences_location_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX event_occurrences_location_id_index ON public.event_occurrences USING btree (location_id);


--
-- Name: event_occurrences_starts_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX event_occurrences_starts_at_index ON public.event_occurrences USING btree (starts_at);


--
-- Name: event_private_accesses_event_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX event_private_accesses_event_id_index ON public.event_private_accesses USING btree (event_id);


--
-- Name: event_private_accesses_user_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX event_private_accesses_user_id_index ON public.event_private_accesses USING btree (user_id);


--
-- Name: event_registration_group_invites_event_id_group_key_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX event_registration_group_invites_event_id_group_key_index ON public.event_registration_group_invites USING btree (event_id, group_key);


--
-- Name: event_registration_group_invites_to_user_id_status_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX event_registration_group_invites_to_user_id_status_index ON public.event_registration_group_invites USING btree (to_user_id, status);


--
-- Name: event_registration_logs_event_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX event_registration_logs_event_id_index ON public.event_registration_logs USING btree (event_id);


--
-- Name: event_registration_logs_occurrence_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX event_registration_logs_occurrence_id_index ON public.event_registration_logs USING btree (occurrence_id);


--
-- Name: event_registration_logs_user_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX event_registration_logs_user_id_index ON public.event_registration_logs USING btree (user_id);


--
-- Name: event_registrations_cancelled_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX event_registrations_cancelled_at_index ON public.event_registrations USING btree (cancelled_at);


--
-- Name: event_registrations_event_id_group_key_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX event_registrations_event_id_group_key_index ON public.event_registrations USING btree (event_id, group_key);


--
-- Name: event_registrations_event_id_position_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX event_registrations_event_id_position_index ON public.event_registrations USING btree (event_id, "position");


--
-- Name: event_registrations_is_cancelled_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX event_registrations_is_cancelled_index ON public.event_registrations USING btree (is_cancelled);


--
-- Name: event_registrations_status_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX event_registrations_status_index ON public.event_registrations USING btree (status);


--
-- Name: event_team_applications_event_id_status_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX event_team_applications_event_id_status_index ON public.event_team_applications USING btree (event_id, status);


--
-- Name: event_team_applications_reviewed_by_user_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX event_team_applications_reviewed_by_user_id_index ON public.event_team_applications USING btree (reviewed_by_user_id);


--
-- Name: event_team_applications_submitted_by_user_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX event_team_applications_submitted_by_user_id_index ON public.event_team_applications USING btree (submitted_by_user_id);


--
-- Name: event_team_invites_event_id_status_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX event_team_invites_event_id_status_index ON public.event_team_invites USING btree (event_id, status);


--
-- Name: event_team_invites_event_team_id_invited_user_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX event_team_invites_event_team_id_invited_user_id_index ON public.event_team_invites USING btree (event_team_id, invited_user_id);


--
-- Name: event_team_member_audits_event_team_id_action_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX event_team_member_audits_event_team_id_action_index ON public.event_team_member_audits USING btree (event_team_id, action);


--
-- Name: event_team_member_audits_performed_by_user_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX event_team_member_audits_performed_by_user_id_index ON public.event_team_member_audits USING btree (performed_by_user_id);


--
-- Name: event_team_member_audits_user_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX event_team_member_audits_user_id_index ON public.event_team_member_audits USING btree (user_id);


--
-- Name: event_team_members_event_team_id_confirmation_status_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX event_team_members_event_team_id_confirmation_status_index ON public.event_team_members USING btree (event_team_id, confirmation_status);


--
-- Name: event_team_members_event_team_id_position_code_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX event_team_members_event_team_id_position_code_index ON public.event_team_members USING btree (event_team_id, position_code);


--
-- Name: event_team_members_event_team_id_role_code_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX event_team_members_event_team_id_role_code_index ON public.event_team_members USING btree (event_team_id, role_code);


--
-- Name: event_team_members_event_team_id_team_role_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX event_team_members_event_team_id_team_role_index ON public.event_team_members USING btree (event_team_id, team_role);


--
-- Name: event_team_members_invited_by_user_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX event_team_members_invited_by_user_id_index ON public.event_team_members USING btree (invited_by_user_id);


--
-- Name: event_team_members_user_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX event_team_members_user_id_index ON public.event_team_members USING btree (user_id);


--
-- Name: event_teams_captain_user_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX event_teams_captain_user_id_index ON public.event_teams USING btree (captain_user_id);


--
-- Name: event_teams_event_id_status_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX event_teams_event_id_status_index ON public.event_teams USING btree (event_id, status);


--
-- Name: event_teams_event_id_team_kind_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX event_teams_event_id_team_kind_index ON public.event_teams USING btree (event_id, team_kind);


--
-- Name: event_teams_is_complete_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX event_teams_is_complete_index ON public.event_teams USING btree (is_complete);


--
-- Name: event_teams_occurrence_id_status_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX event_teams_occurrence_id_status_index ON public.event_teams USING btree (occurrence_id, status);


--
-- Name: event_templates_organizer_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX event_templates_organizer_id_index ON public.event_templates USING btree (organizer_id);


--
-- Name: event_templates_owner_user_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX event_templates_owner_user_id_index ON public.event_templates USING btree (owner_user_id);


--
-- Name: event_templates_user_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX event_templates_user_id_index ON public.event_templates USING btree (user_id);


--
-- Name: event_templates_visibility_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX event_templates_visibility_index ON public.event_templates USING btree (visibility);


--
-- Name: event_tournament_settings_registration_mode_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX event_tournament_settings_registration_mode_index ON public.event_tournament_settings USING btree (registration_mode);


--
-- Name: event_tournament_settings_seeding_mode_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX event_tournament_settings_seeding_mode_index ON public.event_tournament_settings USING btree (seeding_mode);


--
-- Name: event_trainers_event_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX event_trainers_event_idx ON public.event_trainers USING btree (event_id);


--
-- Name: event_trainers_unique; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX event_trainers_unique ON public.event_trainers USING btree (event_id, user_id);


--
-- Name: event_trainers_user_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX event_trainers_user_idx ON public.event_trainers USING btree (user_id);


--
-- Name: events_cancel_self_until_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX events_cancel_self_until_index ON public.events USING btree (cancel_self_until);


--
-- Name: events_is_paid_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX events_is_paid_index ON public.events USING btree (is_paid);


--
-- Name: events_location_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX events_location_id_index ON public.events USING btree (location_id);


--
-- Name: events_organizer_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX events_organizer_id_index ON public.events USING btree (organizer_id);


--
-- Name: events_registration_ends_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX events_registration_ends_at_index ON public.events USING btree (registration_ends_at);


--
-- Name: events_registration_starts_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX events_registration_starts_at_index ON public.events USING btree (registration_starts_at);


--
-- Name: events_season_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX events_season_id_index ON public.events USING btree (season_id);


--
-- Name: events_starts_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX events_starts_at_index ON public.events USING btree (starts_at);


--
-- Name: events_visibility_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX events_visibility_index ON public.events USING btree (visibility);


--
-- Name: friendships_friend_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX friendships_friend_id_index ON public.friendships USING btree (friend_id);


--
-- Name: idx_event_role_slots_available; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_event_role_slots_available ON public.event_role_slots USING btree (event_id) WHERE (taken_slots < max_slots);


--
-- Name: idx_event_role_slots_event; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_event_role_slots_event ON public.event_role_slots USING btree (event_id);


--
-- Name: idx_event_trainer_rate_effective; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_event_trainer_rate_effective ON public.event_trainer_rates USING btree (event_id, user_id, effective_from);


--
-- Name: idx_promotion_history_season; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_promotion_history_season ON public.promotion_history USING btree (season_id, round_number);


--
-- Name: idx_promotion_history_user; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_promotion_history_user ON public.promotion_history USING btree (user_id);


--
-- Name: idx_rating_history_user; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_rating_history_user ON public.player_rating_history USING btree (user_id, recorded_at);


--
-- Name: idx_school_trainer_rate_effective; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_school_trainer_rate_effective ON public.school_trainer_rates USING btree (school_id, user_id, effective_from);


--
-- Name: jobs_queue_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX jobs_queue_index ON public.jobs USING btree (queue);


--
-- Name: king_beach_standings_group_id_rank_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX king_beach_standings_group_id_rank_index ON public.king_beach_standings USING btree (group_id, rank);


--
-- Name: king_of_court_events_stage_id_round_number_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX king_of_court_events_stage_id_round_number_index ON public.king_of_court_events USING btree (stage_id, round_number);


--
-- Name: leagues_direction_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX leagues_direction_index ON public.leagues USING btree (direction);


--
-- Name: leagues_organizer_id_status_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX leagues_organizer_id_status_index ON public.leagues USING btree (organizer_id, status);


--
-- Name: level_scale_changes_scale_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX level_scale_changes_scale_id_index ON public.level_scale_changes USING btree (scale_id);


--
-- Name: level_scale_items_scale_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX level_scale_items_scale_id_index ON public.level_scale_items USING btree (scale_id);


--
-- Name: level_scale_regions_scale_key_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX level_scale_regions_scale_key_index ON public.level_scale_regions USING btree (scale_key);


--
-- Name: level_scales_owner_unique; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX level_scales_owner_unique ON public.level_scales USING btree (owner_type, COALESCE(owner_id, (0)::bigint), owner_key);


--
-- Name: level_test_results_created_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX level_test_results_created_at_index ON public.level_test_results USING btree (created_at);


--
-- Name: level_test_results_level_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX level_test_results_level_index ON public.level_test_results USING btree (level);


--
-- Name: level_test_results_source_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX level_test_results_source_index ON public.level_test_results USING btree (source);


--
-- Name: locations_city_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX locations_city_id_index ON public.locations USING btree (city_id);


--
-- Name: locations_organizer_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX locations_organizer_id_index ON public.locations USING btree (organizer_id);


--
-- Name: match_action_log_match_id_set_number_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX match_action_log_match_id_set_number_index ON public.match_action_log USING btree (match_id, set_number);


--
-- Name: match_lineup_events_match_id_set_number_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX match_lineup_events_match_id_set_number_index ON public.match_lineup_events USING btree (match_id, set_number);


--
-- Name: match_player_stats_user_id_team_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX match_player_stats_user_id_team_id_index ON public.match_player_stats USING btree (user_id, team_id);


--
-- Name: match_rally_events_match_id_set_number_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX match_rally_events_match_id_set_number_index ON public.match_rally_events USING btree (match_id, set_number);


--
-- Name: match_set_lineups_match_id_set_number_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX match_set_lineups_match_id_set_number_index ON public.match_set_lineups USING btree (match_id, set_number);


--
-- Name: max_bindings_user_id_expires_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX max_bindings_user_id_expires_at_index ON public.max_bindings USING btree (user_id, expires_at);


--
-- Name: max_login_attempts_max_user_id_status_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX max_login_attempts_max_user_id_status_index ON public.max_login_attempts USING btree (max_user_id, status);


--
-- Name: media_model_type_model_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX media_model_type_model_id_index ON public.media USING btree (model_type, model_id);


--
-- Name: media_order_column_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX media_order_column_index ON public.media USING btree (order_column);


--
-- Name: mle_match_crid_unique; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX mle_match_crid_unique ON public.match_lineup_events USING btree (match_id, client_request_id) WHERE (client_request_id IS NOT NULL);


--
-- Name: mre_match_crid_unique; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX mre_match_crid_unique ON public.match_rally_events USING btree (match_id, client_request_id) WHERE (client_request_id IS NOT NULL);


--
-- Name: msl_zone_unique; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX msl_zone_unique ON public.match_set_lineups USING btree (match_id, set_number, team_id, zone) WHERE (zone IS NOT NULL);


--
-- Name: notification_deliveries_channel_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX notification_deliveries_channel_index ON public.notification_deliveries USING btree (channel);


--
-- Name: notification_deliveries_event_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX notification_deliveries_event_id_index ON public.notification_deliveries USING btree (event_id);


--
-- Name: notification_deliveries_occurrence_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX notification_deliveries_occurrence_id_index ON public.notification_deliveries USING btree (occurrence_id);


--
-- Name: notification_deliveries_status_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX notification_deliveries_status_index ON public.notification_deliveries USING btree (status);


--
-- Name: notification_deliveries_status_is_retryable_next_retry_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX notification_deliveries_status_is_retryable_next_retry_at_index ON public.notification_deliveries USING btree (status, is_retryable, next_retry_at);


--
-- Name: notification_deliveries_type_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX notification_deliveries_type_index ON public.notification_deliveries USING btree (type);


--
-- Name: notification_deliveries_user_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX notification_deliveries_user_id_index ON public.notification_deliveries USING btree (user_id);


--
-- Name: notification_templates_code_channel_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX notification_templates_code_channel_index ON public.notification_templates USING btree (code, channel);


--
-- Name: notification_templates_is_active_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX notification_templates_is_active_index ON public.notification_templates USING btree (is_active);


--
-- Name: notifications_notifiable_type_notifiable_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX notifications_notifiable_type_notifiable_id_index ON public.notifications USING btree (notifiable_type, notifiable_id);


--
-- Name: occurrence_waitlist_occurrence_id_created_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX occurrence_waitlist_occurrence_id_created_at_index ON public.occurrence_waitlist USING btree (occurrence_id, created_at);


--
-- Name: organizer_minor_approvals_organizer_id_status_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX organizer_minor_approvals_organizer_id_status_index ON public.organizer_minor_approvals USING btree (organizer_id, status);


--
-- Name: organizer_minor_approvals_user_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX organizer_minor_approvals_user_id_index ON public.organizer_minor_approvals USING btree (user_id);


--
-- Name: organizer_minor_level_asks_user_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX organizer_minor_level_asks_user_id_index ON public.organizer_minor_level_asks USING btree (user_id);


--
-- Name: organizer_requests_status_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX organizer_requests_status_index ON public.organizer_requests USING btree (status);


--
-- Name: organizer_requests_user_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX organizer_requests_user_id_index ON public.organizer_requests USING btree (user_id);


--
-- Name: page_views_entity_type_entity_id_created_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX page_views_entity_type_entity_id_created_at_index ON public.page_views USING btree (entity_type, entity_id, created_at);


--
-- Name: page_views_entity_type_entity_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX page_views_entity_type_entity_id_index ON public.page_views USING btree (entity_type, entity_id);


--
-- Name: page_views_user_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX page_views_user_id_index ON public.page_views USING btree (user_id);


--
-- Name: payment_late_marks_organizer_id_marked_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX payment_late_marks_organizer_id_marked_at_index ON public.payment_late_marks USING btree (organizer_id, marked_at);


--
-- Name: payment_late_marks_organizer_id_user_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX payment_late_marks_organizer_id_user_id_index ON public.payment_late_marks USING btree (organizer_id, user_id);


--
-- Name: payments_status_expires_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX payments_status_expires_at_index ON public.payments USING btree (status, expires_at);


--
-- Name: payments_user_id_status_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX payments_user_id_status_index ON public.payments USING btree (user_id, status);


--
-- Name: personal_access_tokens_expires_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX personal_access_tokens_expires_at_index ON public.personal_access_tokens USING btree (expires_at);


--
-- Name: personal_access_tokens_tokenable_type_tokenable_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX personal_access_tokens_tokenable_type_tokenable_id_index ON public.personal_access_tokens USING btree (tokenable_type, tokenable_id);


--
-- Name: player_follows_followed_user_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX player_follows_followed_user_id_index ON public.player_follows USING btree (followed_user_id);


--
-- Name: player_rating_adjustments_user_id_direction_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX player_rating_adjustments_user_id_direction_id_index ON public.player_rating_adjustments USING btree (user_id, direction, id);


--
-- Name: player_rating_anchors_user_id_direction_effective_from_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX player_rating_anchors_user_id_direction_effective_from_index ON public.player_rating_anchors USING btree (user_id, direction, effective_from);


--
-- Name: player_rating_recalcs_batch_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX player_rating_recalcs_batch_index ON public.player_rating_recalcs USING btree (batch);


--
-- Name: player_rating_recalcs_user_id_direction_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX player_rating_recalcs_user_id_direction_index ON public.player_rating_recalcs USING btree (user_id, direction);


--
-- Name: player_tournament_stats_occurrence_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX player_tournament_stats_occurrence_id_index ON public.player_tournament_stats USING btree (occurrence_id);


--
-- Name: player_tournament_stats_user_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX player_tournament_stats_user_id_index ON public.player_tournament_stats USING btree (user_id);


--
-- Name: premium_subscriptions_expires_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX premium_subscriptions_expires_at_index ON public.premium_subscriptions USING btree (expires_at);


--
-- Name: premium_subscriptions_user_id_status_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX premium_subscriptions_user_id_status_index ON public.premium_subscriptions USING btree (user_id, status);


--
-- Name: profile_visits_profile_user_id_visited_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX profile_visits_profile_user_id_visited_at_index ON public.profile_visits USING btree (profile_user_id, visited_at);


--
-- Name: profile_visits_visitor_user_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX profile_visits_visitor_user_id_index ON public.profile_visits USING btree (visitor_user_id);


--
-- Name: sessions_last_activity_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX sessions_last_activity_index ON public.sessions USING btree (last_activity);


--
-- Name: sessions_user_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX sessions_user_id_index ON public.sessions USING btree (user_id);


--
-- Name: staff_logs_organizer_id_created_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX staff_logs_organizer_id_created_at_index ON public.staff_logs USING btree (organizer_id, created_at);


--
-- Name: staff_logs_staff_user_id_created_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX staff_logs_staff_user_id_created_at_index ON public.staff_logs USING btree (staff_user_id, created_at);


--
-- Name: subscription_auto_bookings_event_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX subscription_auto_bookings_event_id_index ON public.subscription_auto_bookings USING btree (event_id);


--
-- Name: subscription_coupon_logs_entity_type_entity_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX subscription_coupon_logs_entity_type_entity_id_index ON public.subscription_coupon_logs USING btree (entity_type, entity_id);


--
-- Name: subscription_coupon_logs_user_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX subscription_coupon_logs_user_id_index ON public.subscription_coupon_logs USING btree (user_id);


--
-- Name: subscription_templates_organizer_id_is_active_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX subscription_templates_organizer_id_is_active_index ON public.subscription_templates USING btree (organizer_id, is_active);


--
-- Name: subscription_usages_occurrence_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX subscription_usages_occurrence_id_index ON public.subscription_usages USING btree (occurrence_id);


--
-- Name: subscription_usages_subscription_id_action_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX subscription_usages_subscription_id_action_index ON public.subscription_usages USING btree (subscription_id, action);


--
-- Name: subscriptions_organizer_id_status_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX subscriptions_organizer_id_status_index ON public.subscriptions USING btree (organizer_id, status);


--
-- Name: subscriptions_user_id_status_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX subscriptions_user_id_status_index ON public.subscriptions USING btree (user_id, status);


--
-- Name: team_substitutions_league_id_status_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX team_substitutions_league_id_status_index ON public.team_substitutions USING btree (league_id, status);


--
-- Name: team_substitutions_substitute_player_id_occurrence_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX team_substitutions_substitute_player_id_occurrence_id_index ON public.team_substitutions USING btree (substitute_player_id, occurrence_id);


--
-- Name: telegram_notify_bindings_user_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX telegram_notify_bindings_user_id_index ON public.telegram_notify_bindings USING btree (user_id);


--
-- Name: tournament_group_teams_team_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX tournament_group_teams_team_id_index ON public.tournament_group_teams USING btree (team_id);


--
-- Name: tournament_groups_stage_id_sort_order_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX tournament_groups_stage_id_sort_order_index ON public.tournament_groups USING btree (stage_id, sort_order);


--
-- Name: tournament_league_teams_league_id_reserve_position_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX tournament_league_teams_league_id_reserve_position_index ON public.tournament_league_teams USING btree (league_id, reserve_position);


--
-- Name: tournament_league_teams_league_id_status_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX tournament_league_teams_league_id_status_index ON public.tournament_league_teams USING btree (league_id, status);


--
-- Name: tournament_league_teams_user_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX tournament_league_teams_user_id_index ON public.tournament_league_teams USING btree (user_id);


--
-- Name: tournament_leagues_season_id_sort_order_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX tournament_leagues_season_id_sort_order_index ON public.tournament_leagues USING btree (season_id, sort_order);


--
-- Name: tournament_matches_court_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX tournament_matches_court_id_index ON public.tournament_matches USING btree (court_id);


--
-- Name: tournament_matches_scheduled_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX tournament_matches_scheduled_at_index ON public.tournament_matches USING btree (scheduled_at);


--
-- Name: tournament_matches_stage_id_group_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX tournament_matches_stage_id_group_id_index ON public.tournament_matches USING btree (stage_id, group_id);


--
-- Name: tournament_matches_stage_id_round_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX tournament_matches_stage_id_round_index ON public.tournament_matches USING btree (stage_id, round);


--
-- Name: tournament_matches_status_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX tournament_matches_status_index ON public.tournament_matches USING btree (status);


--
-- Name: tournament_matches_team_away_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX tournament_matches_team_away_id_index ON public.tournament_matches USING btree (team_away_id);


--
-- Name: tournament_matches_team_home_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX tournament_matches_team_home_id_index ON public.tournament_matches USING btree (team_home_id);


--
-- Name: tournament_season_events_league_id_round_number_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX tournament_season_events_league_id_round_number_index ON public.tournament_season_events USING btree (league_id, round_number);


--
-- Name: tournament_season_events_occurrence_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX tournament_season_events_occurrence_id_index ON public.tournament_season_events USING btree (occurrence_id);


--
-- Name: tournament_season_stats_season_id_league_id_match_win_rate_inde; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX tournament_season_stats_season_id_league_id_match_win_rate_inde ON public.tournament_season_stats USING btree (season_id, league_id, match_win_rate);


--
-- Name: tournament_seasons_organizer_id_status_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX tournament_seasons_organizer_id_status_index ON public.tournament_seasons USING btree (organizer_id, status);


--
-- Name: tournament_seasons_starts_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX tournament_seasons_starts_at_index ON public.tournament_seasons USING btree (starts_at);


--
-- Name: tournament_stages_event_id_sort_order_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX tournament_stages_event_id_sort_order_index ON public.tournament_stages USING btree (event_id, sort_order);


--
-- Name: tournament_stages_occurrence_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX tournament_stages_occurrence_id_index ON public.tournament_stages USING btree (occurrence_id);


--
-- Name: tournament_standings_stage_id_group_id_rank_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX tournament_standings_stage_id_group_id_rank_index ON public.tournament_standings USING btree (stage_id, group_id, rank);


--
-- Name: tournament_tiebreakers_stage_id_group_id_status_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX tournament_tiebreakers_stage_id_group_id_status_index ON public.tournament_tiebreakers USING btree (stage_id, group_id, status);


--
-- Name: tse_season_event_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX tse_season_event_index ON public.tournament_season_events USING btree (season_id, event_id);


--
-- Name: tts_stage_group_status_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX tts_stage_group_status_idx ON public.tournament_tiebreaker_sets USING btree (stage_id, group_id, status);


--
-- Name: upcoming_dismissals_event_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX upcoming_dismissals_event_id_index ON public.upcoming_dismissals USING btree (event_id);


--
-- Name: user_consents_user_id_type_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX user_consents_user_id_type_index ON public.user_consents USING btree (user_id, type);


--
-- Name: user_notification_channels_user_id_platform_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX user_notification_channels_user_id_platform_index ON public.user_notification_channels USING btree (user_id, platform);


--
-- Name: user_notifications_user_id_read_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX user_notifications_user_id_read_at_index ON public.user_notifications USING btree (user_id, read_at);


--
-- Name: user_notifications_user_id_type_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX user_notifications_user_id_type_index ON public.user_notifications USING btree (user_id, type);


--
-- Name: user_restrictions_ends_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX user_restrictions_ends_at_index ON public.user_restrictions USING btree (ends_at);


--
-- Name: user_restrictions_scope_organizer_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX user_restrictions_scope_organizer_id_index ON public.user_restrictions USING btree (scope, organizer_id);


--
-- Name: user_restrictions_user_id_scope_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX user_restrictions_user_id_scope_index ON public.user_restrictions USING btree (user_id, scope);


--
-- Name: users_apple_id_unique; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX users_apple_id_unique ON public.users USING btree (apple_id) WHERE (deleted_at IS NULL);


--
-- Name: users_deleted_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX users_deleted_at_index ON public.users USING btree (deleted_at);


--
-- Name: users_fullname_trgm_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX users_fullname_trgm_idx ON public.users USING gin (lower((((first_name)::text || ' '::text) || (last_name)::text)) public.gin_trgm_ops);


--
-- Name: users_gender_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX users_gender_index ON public.users USING btree (gender);


--
-- Name: users_google_id_unique; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX users_google_id_unique ON public.users USING btree (google_id) WHERE (deleted_at IS NULL);


--
-- Name: users_height_cm_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX users_height_cm_index ON public.users USING btree (height_cm);


--
-- Name: users_is_bot_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX users_is_bot_index ON public.users USING btree (is_bot);


--
-- Name: users_is_hidden_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX users_is_hidden_index ON public.users USING btree (is_hidden);


--
-- Name: users_is_test_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX users_is_test_index ON public.users USING btree (is_test);


--
-- Name: users_max_chat_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX users_max_chat_id_index ON public.users USING btree (max_chat_id);


--
-- Name: users_max_user_id_unique; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX users_max_user_id_unique ON public.users USING btree (max_user_id) WHERE ((deleted_at IS NULL) AND (max_user_id IS NOT NULL));


--
-- Name: users_placeholder_owner_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX users_placeholder_owner_idx ON public.users USING btree (is_placeholder, created_by_user_id);


--
-- Name: users_role_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX users_role_index ON public.users USING btree (role);


--
-- Name: users_search_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX users_search_idx ON public.users USING btree (last_name, first_name);


--
-- Name: users_telegram_id_unique; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX users_telegram_id_unique ON public.users USING btree (telegram_id) WHERE (deleted_at IS NULL);


--
-- Name: users_telegram_notify_chat_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX users_telegram_notify_chat_id_index ON public.users USING btree (telegram_notify_chat_id);


--
-- Name: users_telegram_user_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX users_telegram_user_id_index ON public.users USING btree (telegram_user_id);


--
-- Name: users_vk_id_unique; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX users_vk_id_unique ON public.users USING btree (vk_id) WHERE (deleted_at IS NULL);


--
-- Name: users_vk_notify_user_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX users_vk_notify_user_id_index ON public.users USING btree (vk_notify_user_id);


--
-- Name: users_yandex_id_unique; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX users_yandex_id_unique ON public.users USING btree (yandex_id) WHERE (deleted_at IS NULL);


--
-- Name: vk_notify_bindings_user_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX vk_notify_bindings_user_id_index ON public.vk_notify_bindings USING btree (user_id);


--
-- Name: account_delete_requests account_delete_requests_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.account_delete_requests
    ADD CONSTRAINT account_delete_requests_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: account_link_audits account_link_audits_link_code_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.account_link_audits
    ADD CONSTRAINT account_link_audits_link_code_id_foreign FOREIGN KEY (link_code_id) REFERENCES public.account_link_codes(id) ON DELETE SET NULL;


--
-- Name: account_link_audits account_link_audits_linked_from_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.account_link_audits
    ADD CONSTRAINT account_link_audits_linked_from_user_id_foreign FOREIGN KEY (linked_from_user_id) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: account_link_audits account_link_audits_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.account_link_audits
    ADD CONSTRAINT account_link_audits_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: account_link_codes account_link_codes_consumed_by_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.account_link_codes
    ADD CONSTRAINT account_link_codes_consumed_by_user_id_foreign FOREIGN KEY (consumed_by_user_id) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: account_link_codes account_link_codes_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.account_link_codes
    ADD CONSTRAINT account_link_codes_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: account_links account_links_merged_from_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.account_links
    ADD CONSTRAINT account_links_merged_from_user_id_foreign FOREIGN KEY (merged_from_user_id) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: account_links account_links_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.account_links
    ADD CONSTRAINT account_links_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: activity_hr_samples activity_hr_samples_session_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.activity_hr_samples
    ADD CONSTRAINT activity_hr_samples_session_id_foreign FOREIGN KEY (session_id) REFERENCES public.activity_sessions(id) ON DELETE CASCADE;


--
-- Name: activity_jump_events activity_jump_events_session_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.activity_jump_events
    ADD CONSTRAINT activity_jump_events_session_id_foreign FOREIGN KEY (session_id) REFERENCES public.activity_sessions(id) ON DELETE CASCADE;


--
-- Name: activity_record_prompts activity_record_prompts_occurrence_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.activity_record_prompts
    ADD CONSTRAINT activity_record_prompts_occurrence_id_foreign FOREIGN KEY (occurrence_id) REFERENCES public.event_occurrences(id) ON DELETE CASCADE;


--
-- Name: activity_record_prompts activity_record_prompts_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.activity_record_prompts
    ADD CONSTRAINT activity_record_prompts_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: activity_sessions activity_sessions_device_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.activity_sessions
    ADD CONSTRAINT activity_sessions_device_id_foreign FOREIGN KEY (device_id) REFERENCES public.athlete_devices(id) ON DELETE SET NULL;


--
-- Name: activity_sessions activity_sessions_occurrence_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.activity_sessions
    ADD CONSTRAINT activity_sessions_occurrence_id_foreign FOREIGN KEY (occurrence_id) REFERENCES public.event_occurrences(id);


--
-- Name: activity_sessions activity_sessions_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.activity_sessions
    ADD CONSTRAINT activity_sessions_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: admin_audits admin_audits_actor_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.admin_audits
    ADD CONSTRAINT admin_audits_actor_user_id_foreign FOREIGN KEY (actor_user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: athlete_devices athlete_devices_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.athlete_devices
    ADD CONSTRAINT athlete_devices_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: athlete_profiles athlete_profiles_preferred_device_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.athlete_profiles
    ADD CONSTRAINT athlete_profiles_preferred_device_id_foreign FOREIGN KEY (preferred_device_id) REFERENCES public.athlete_devices(id) ON DELETE SET NULL;


--
-- Name: athlete_profiles athlete_profiles_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.athlete_profiles
    ADD CONSTRAINT athlete_profiles_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: biometric_devices biometric_devices_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.biometric_devices
    ADD CONSTRAINT biometric_devices_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: broadcast_channels broadcast_channels_organizer_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.broadcast_channels
    ADD CONSTRAINT broadcast_channels_organizer_id_foreign FOREIGN KEY (organizer_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: broadcast_court_overrides broadcast_court_overrides_court_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.broadcast_court_overrides
    ADD CONSTRAINT broadcast_court_overrides_court_id_foreign FOREIGN KEY (court_id) REFERENCES public.event_courts(id) ON DELETE CASCADE;


--
-- Name: broadcast_court_overrides broadcast_court_overrides_manual_match_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.broadcast_court_overrides
    ADD CONSTRAINT broadcast_court_overrides_manual_match_id_foreign FOREIGN KEY (manual_match_id) REFERENCES public.tournament_matches(id) ON DELETE SET NULL;


--
-- Name: broadcast_destinations broadcast_destinations_channel_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.broadcast_destinations
    ADD CONSTRAINT broadcast_destinations_channel_id_foreign FOREIGN KEY (channel_id) REFERENCES public.broadcast_channels(id) ON DELETE SET NULL;


--
-- Name: broadcast_destinations broadcast_destinations_court_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.broadcast_destinations
    ADD CONSTRAINT broadcast_destinations_court_id_foreign FOREIGN KEY (court_id) REFERENCES public.event_courts(id) ON DELETE CASCADE;


--
-- Name: broadcast_links broadcast_links_assigned_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.broadcast_links
    ADD CONSTRAINT broadcast_links_assigned_user_id_foreign FOREIGN KEY (assigned_user_id) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: broadcast_links broadcast_links_court_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.broadcast_links
    ADD CONSTRAINT broadcast_links_court_id_foreign FOREIGN KEY (court_id) REFERENCES public.event_courts(id) ON DELETE CASCADE;


--
-- Name: broadcast_links broadcast_links_created_by_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.broadcast_links
    ADD CONSTRAINT broadcast_links_created_by_user_id_foreign FOREIGN KEY (created_by_user_id) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: broadcast_links broadcast_links_event_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.broadcast_links
    ADD CONSTRAINT broadcast_links_event_id_foreign FOREIGN KEY (event_id) REFERENCES public.events(id) ON DELETE CASCADE;


--
-- Name: broadcast_links broadcast_links_last_actor_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.broadcast_links
    ADD CONSTRAINT broadcast_links_last_actor_user_id_foreign FOREIGN KEY (last_actor_user_id) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: broadcast_links broadcast_links_occurrence_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.broadcast_links
    ADD CONSTRAINT broadcast_links_occurrence_id_foreign FOREIGN KEY (occurrence_id) REFERENCES public.event_occurrences(id) ON DELETE CASCADE;


--
-- Name: broadcast_recipients broadcast_recipients_broadcast_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.broadcast_recipients
    ADD CONSTRAINT broadcast_recipients_broadcast_id_foreign FOREIGN KEY (broadcast_id) REFERENCES public.broadcasts(id) ON DELETE CASCADE;


--
-- Name: broadcast_recipients broadcast_recipients_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.broadcast_recipients
    ADD CONSTRAINT broadcast_recipients_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: broadcast_settings broadcast_settings_event_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.broadcast_settings
    ADD CONSTRAINT broadcast_settings_event_id_foreign FOREIGN KEY (event_id) REFERENCES public.events(id) ON DELETE CASCADE;


--
-- Name: broadcast_settings broadcast_settings_occurrence_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.broadcast_settings
    ADD CONSTRAINT broadcast_settings_occurrence_id_foreign FOREIGN KEY (occurrence_id) REFERENCES public.event_occurrences(id) ON DELETE CASCADE;


--
-- Name: broadcast_team_styles broadcast_team_styles_event_team_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.broadcast_team_styles
    ADD CONSTRAINT broadcast_team_styles_event_team_id_foreign FOREIGN KEY (event_team_id) REFERENCES public.event_teams(id) ON DELETE CASCADE;


--
-- Name: broadcasts broadcasts_created_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.broadcasts
    ADD CONSTRAINT broadcasts_created_by_foreign FOREIGN KEY (created_by) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: channel_bind_requests channel_bind_requests_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.channel_bind_requests
    ADD CONSTRAINT channel_bind_requests_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: city_aliases city_aliases_city_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.city_aliases
    ADD CONSTRAINT city_aliases_city_id_foreign FOREIGN KEY (city_id) REFERENCES public.cities(id) ON DELETE CASCADE;


--
-- Name: club_organizer_trust club_organizer_trust_location_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.club_organizer_trust
    ADD CONSTRAINT club_organizer_trust_location_id_foreign FOREIGN KEY (location_id) REFERENCES public.locations(id) ON DELETE CASCADE;


--
-- Name: club_organizer_trust club_organizer_trust_organizer_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.club_organizer_trust
    ADD CONSTRAINT club_organizer_trust_organizer_id_foreign FOREIGN KEY (organizer_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: coupon_templates coupon_templates_organizer_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.coupon_templates
    ADD CONSTRAINT coupon_templates_organizer_id_foreign FOREIGN KEY (organizer_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: coupons coupons_organizer_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.coupons
    ADD CONSTRAINT coupons_organizer_id_foreign FOREIGN KEY (organizer_id) REFERENCES public.users(id);


--
-- Name: coupons coupons_template_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.coupons
    ADD CONSTRAINT coupons_template_id_foreign FOREIGN KEY (template_id) REFERENCES public.coupon_templates(id);


--
-- Name: coupons coupons_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.coupons
    ADD CONSTRAINT coupons_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: court_bookings court_bookings_court_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.court_bookings
    ADD CONSTRAINT court_bookings_court_id_foreign FOREIGN KEY (court_id) REFERENCES public.location_courts(id) ON DELETE CASCADE;


--
-- Name: court_bookings court_bookings_event_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.court_bookings
    ADD CONSTRAINT court_bookings_event_id_foreign FOREIGN KEY (event_id) REFERENCES public.events(id) ON DELETE SET NULL;


--
-- Name: court_bookings court_bookings_occurrence_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.court_bookings
    ADD CONSTRAINT court_bookings_occurrence_id_foreign FOREIGN KEY (occurrence_id) REFERENCES public.event_occurrences(id) ON DELETE SET NULL;


--
-- Name: court_bookings court_bookings_parent_booking_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.court_bookings
    ADD CONSTRAINT court_bookings_parent_booking_id_foreign FOREIGN KEY (parent_booking_id) REFERENCES public.court_bookings(id) ON DELETE SET NULL;


--
-- Name: court_bookings court_bookings_rental_client_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.court_bookings
    ADD CONSTRAINT court_bookings_rental_client_id_foreign FOREIGN KEY (rental_client_id) REFERENCES public.rental_clients(id) ON DELETE SET NULL;


--
-- Name: court_bookings court_bookings_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.court_bookings
    ADD CONSTRAINT court_bookings_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: court_price_rules court_price_rules_court_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.court_price_rules
    ADD CONSTRAINT court_price_rules_court_id_foreign FOREIGN KEY (court_id) REFERENCES public.location_courts(id) ON DELETE CASCADE;


--
-- Name: court_price_rules court_price_rules_direction_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.court_price_rules
    ADD CONSTRAINT court_price_rules_direction_id_foreign FOREIGN KEY (direction_id) REFERENCES public.location_directions(id) ON DELETE CASCADE;


--
-- Name: device_tokens device_tokens_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.device_tokens
    ADD CONSTRAINT device_tokens_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: event_channel_messages event_channel_messages_channel_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_channel_messages
    ADD CONSTRAINT event_channel_messages_channel_id_foreign FOREIGN KEY (channel_id) REFERENCES public.user_notification_channels(id) ON DELETE CASCADE;


--
-- Name: event_channel_messages event_channel_messages_event_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_channel_messages
    ADD CONSTRAINT event_channel_messages_event_id_foreign FOREIGN KEY (event_id) REFERENCES public.events(id) ON DELETE CASCADE;


--
-- Name: event_channel_messages event_channel_messages_occurrence_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_channel_messages
    ADD CONSTRAINT event_channel_messages_occurrence_id_foreign FOREIGN KEY (occurrence_id) REFERENCES public.event_occurrences(id) ON DELETE CASCADE;


--
-- Name: event_courts event_courts_event_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_courts
    ADD CONSTRAINT event_courts_event_id_foreign FOREIGN KEY (event_id) REFERENCES public.events(id) ON DELETE CASCADE;


--
-- Name: event_courts event_courts_occurrence_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_courts
    ADD CONSTRAINT event_courts_occurrence_id_foreign FOREIGN KEY (occurrence_id) REFERENCES public.event_occurrences(id) ON DELETE CASCADE;


--
-- Name: event_drafts event_drafts_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_drafts
    ADD CONSTRAINT event_drafts_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: event_game_settings event_game_settings_event_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_game_settings
    ADD CONSTRAINT event_game_settings_event_id_foreign FOREIGN KEY (event_id) REFERENCES public.events(id) ON DELETE CASCADE;


--
-- Name: event_jersey_numbers event_jersey_numbers_event_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_jersey_numbers
    ADD CONSTRAINT event_jersey_numbers_event_id_foreign FOREIGN KEY (event_id) REFERENCES public.events(id) ON DELETE CASCADE;


--
-- Name: event_jersey_numbers event_jersey_numbers_updated_by_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_jersey_numbers
    ADD CONSTRAINT event_jersey_numbers_updated_by_user_id_foreign FOREIGN KEY (updated_by_user_id) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: event_jersey_numbers event_jersey_numbers_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_jersey_numbers
    ADD CONSTRAINT event_jersey_numbers_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: event_likes event_likes_event_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_likes
    ADD CONSTRAINT event_likes_event_id_foreign FOREIGN KEY (event_id) REFERENCES public.events(id) ON DELETE CASCADE;


--
-- Name: event_likes event_likes_occurrence_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_likes
    ADD CONSTRAINT event_likes_occurrence_id_foreign FOREIGN KEY (occurrence_id) REFERENCES public.event_occurrences(id) ON DELETE CASCADE;


--
-- Name: event_likes event_likes_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_likes
    ADD CONSTRAINT event_likes_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: event_notification_channels event_notification_channels_channel_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_notification_channels
    ADD CONSTRAINT event_notification_channels_channel_id_foreign FOREIGN KEY (channel_id) REFERENCES public.user_notification_channels(id) ON DELETE CASCADE;


--
-- Name: event_notification_channels event_notification_channels_event_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_notification_channels
    ADD CONSTRAINT event_notification_channels_event_id_foreign FOREIGN KEY (event_id) REFERENCES public.events(id) ON DELETE CASCADE;


--
-- Name: event_occurrence_game_settings event_occurrence_game_settings_occurrence_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_occurrence_game_settings
    ADD CONSTRAINT event_occurrence_game_settings_occurrence_id_foreign FOREIGN KEY (occurrence_id) REFERENCES public.event_occurrences(id) ON DELETE CASCADE;


--
-- Name: event_occurrence_quorum_log event_occurrence_quorum_log_occurrence_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_occurrence_quorum_log
    ADD CONSTRAINT event_occurrence_quorum_log_occurrence_id_foreign FOREIGN KEY (occurrence_id) REFERENCES public.event_occurrences(id) ON DELETE CASCADE;


--
-- Name: event_occurrence_stats event_occurrence_stats_occurrence_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_occurrence_stats
    ADD CONSTRAINT event_occurrence_stats_occurrence_id_foreign FOREIGN KEY (occurrence_id) REFERENCES public.event_occurrences(id) ON DELETE CASCADE;


--
-- Name: event_occurrence_trainers event_occurrence_trainers_occurrence_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_occurrence_trainers
    ADD CONSTRAINT event_occurrence_trainers_occurrence_id_foreign FOREIGN KEY (occurrence_id) REFERENCES public.event_occurrences(id) ON DELETE CASCADE;


--
-- Name: event_occurrence_trainers event_occurrence_trainers_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_occurrence_trainers
    ADD CONSTRAINT event_occurrence_trainers_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: event_occurrences event_occurrences_event_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_occurrences
    ADD CONSTRAINT event_occurrences_event_id_foreign FOREIGN KEY (event_id) REFERENCES public.events(id) ON DELETE CASCADE;


--
-- Name: event_occurrences event_occurrences_trainer_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_occurrences
    ADD CONSTRAINT event_occurrences_trainer_user_id_foreign FOREIGN KEY (trainer_user_id) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: event_registration_group_invites event_registration_group_invites_event_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_registration_group_invites
    ADD CONSTRAINT event_registration_group_invites_event_id_foreign FOREIGN KEY (event_id) REFERENCES public.events(id) ON DELETE CASCADE;


--
-- Name: event_registration_group_invites event_registration_group_invites_from_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_registration_group_invites
    ADD CONSTRAINT event_registration_group_invites_from_user_id_foreign FOREIGN KEY (from_user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: event_registration_group_invites event_registration_group_invites_to_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_registration_group_invites
    ADD CONSTRAINT event_registration_group_invites_to_user_id_foreign FOREIGN KEY (to_user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: event_registration_logs event_registration_logs_registration_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_registration_logs
    ADD CONSTRAINT event_registration_logs_registration_id_foreign FOREIGN KEY (registration_id) REFERENCES public.event_registrations(id) ON DELETE CASCADE;


--
-- Name: event_registrations event_registrations_event_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_registrations
    ADD CONSTRAINT event_registrations_event_id_foreign FOREIGN KEY (event_id) REFERENCES public.events(id) ON DELETE CASCADE;


--
-- Name: event_registrations event_registrations_occurrence_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_registrations
    ADD CONSTRAINT event_registrations_occurrence_id_foreign FOREIGN KEY (occurrence_id) REFERENCES public.event_occurrences(id) ON DELETE CASCADE;


--
-- Name: event_registrations event_registrations_premium_auto_booking_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_registrations
    ADD CONSTRAINT event_registrations_premium_auto_booking_id_foreign FOREIGN KEY (premium_auto_booking_id) REFERENCES public.premium_auto_bookings(id) ON DELETE SET NULL;


--
-- Name: event_registrations event_registrations_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_registrations
    ADD CONSTRAINT event_registrations_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: event_role_slots event_role_slots_event_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_role_slots
    ADD CONSTRAINT event_role_slots_event_id_foreign FOREIGN KEY (event_id) REFERENCES public.events(id) ON DELETE CASCADE;


--
-- Name: event_team_applications event_team_applications_event_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_team_applications
    ADD CONSTRAINT event_team_applications_event_id_foreign FOREIGN KEY (event_id) REFERENCES public.events(id) ON DELETE CASCADE;


--
-- Name: event_team_applications event_team_applications_event_team_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_team_applications
    ADD CONSTRAINT event_team_applications_event_team_id_foreign FOREIGN KEY (event_team_id) REFERENCES public.event_teams(id) ON DELETE CASCADE;


--
-- Name: event_team_applications event_team_applications_reviewed_by_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_team_applications
    ADD CONSTRAINT event_team_applications_reviewed_by_user_id_foreign FOREIGN KEY (reviewed_by_user_id) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: event_team_applications event_team_applications_submitted_by_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_team_applications
    ADD CONSTRAINT event_team_applications_submitted_by_user_id_foreign FOREIGN KEY (submitted_by_user_id) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: event_team_invites event_team_invites_event_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_team_invites
    ADD CONSTRAINT event_team_invites_event_id_foreign FOREIGN KEY (event_id) REFERENCES public.events(id) ON DELETE CASCADE;


--
-- Name: event_team_invites event_team_invites_event_team_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_team_invites
    ADD CONSTRAINT event_team_invites_event_team_id_foreign FOREIGN KEY (event_team_id) REFERENCES public.event_teams(id) ON DELETE CASCADE;


--
-- Name: event_team_invites event_team_invites_invited_by_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_team_invites
    ADD CONSTRAINT event_team_invites_invited_by_user_id_foreign FOREIGN KEY (invited_by_user_id) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: event_team_invites event_team_invites_invited_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_team_invites
    ADD CONSTRAINT event_team_invites_invited_user_id_foreign FOREIGN KEY (invited_user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: event_team_member_audits event_team_member_audits_event_team_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_team_member_audits
    ADD CONSTRAINT event_team_member_audits_event_team_id_foreign FOREIGN KEY (event_team_id) REFERENCES public.event_teams(id) ON DELETE CASCADE;


--
-- Name: event_team_member_audits event_team_member_audits_performed_by_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_team_member_audits
    ADD CONSTRAINT event_team_member_audits_performed_by_user_id_foreign FOREIGN KEY (performed_by_user_id) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: event_team_member_audits event_team_member_audits_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_team_member_audits
    ADD CONSTRAINT event_team_member_audits_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: event_team_members event_team_members_event_team_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_team_members
    ADD CONSTRAINT event_team_members_event_team_id_foreign FOREIGN KEY (event_team_id) REFERENCES public.event_teams(id) ON DELETE CASCADE;


--
-- Name: event_team_members event_team_members_invited_by_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_team_members
    ADD CONSTRAINT event_team_members_invited_by_user_id_foreign FOREIGN KEY (invited_by_user_id) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: event_team_members event_team_members_payment_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_team_members
    ADD CONSTRAINT event_team_members_payment_id_foreign FOREIGN KEY (payment_id) REFERENCES public.payments(id) ON DELETE SET NULL;


--
-- Name: event_team_members event_team_members_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_team_members
    ADD CONSTRAINT event_team_members_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: event_teams event_teams_captain_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_teams
    ADD CONSTRAINT event_teams_captain_user_id_foreign FOREIGN KEY (captain_user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: event_teams event_teams_event_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_teams
    ADD CONSTRAINT event_teams_event_id_foreign FOREIGN KEY (event_id) REFERENCES public.events(id) ON DELETE CASCADE;


--
-- Name: event_teams event_teams_occurrence_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_teams
    ADD CONSTRAINT event_teams_occurrence_id_foreign FOREIGN KEY (occurrence_id) REFERENCES public.event_occurrences(id) ON DELETE SET NULL;


--
-- Name: event_teams event_teams_payment_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_teams
    ADD CONSTRAINT event_teams_payment_id_foreign FOREIGN KEY (payment_id) REFERENCES public.payments(id) ON DELETE SET NULL;


--
-- Name: event_templates event_templates_organizer_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_templates
    ADD CONSTRAINT event_templates_organizer_id_foreign FOREIGN KEY (organizer_id) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: event_templates event_templates_owner_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_templates
    ADD CONSTRAINT event_templates_owner_user_id_foreign FOREIGN KEY (owner_user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: event_templates event_templates_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_templates
    ADD CONSTRAINT event_templates_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: event_tournament_settings event_tournament_settings_event_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_tournament_settings
    ADD CONSTRAINT event_tournament_settings_event_id_foreign FOREIGN KEY (event_id) REFERENCES public.events(id) ON DELETE CASCADE;


--
-- Name: event_trainer_rates event_trainer_rates_created_by_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_trainer_rates
    ADD CONSTRAINT event_trainer_rates_created_by_user_id_foreign FOREIGN KEY (created_by_user_id) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: event_trainer_rates event_trainer_rates_event_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_trainer_rates
    ADD CONSTRAINT event_trainer_rates_event_id_foreign FOREIGN KEY (event_id) REFERENCES public.events(id) ON DELETE CASCADE;


--
-- Name: event_trainer_rates event_trainer_rates_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.event_trainer_rates
    ADD CONSTRAINT event_trainer_rates_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: events events_brand_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.events
    ADD CONSTRAINT events_brand_id_foreign FOREIGN KEY (brand_id) REFERENCES public.brands(id) ON DELETE SET NULL;


--
-- Name: events events_court_booking_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.events
    ADD CONSTRAINT events_court_booking_id_foreign FOREIGN KEY (court_booking_id) REFERENCES public.court_bookings(id) ON DELETE SET NULL;


--
-- Name: events events_location_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.events
    ADD CONSTRAINT events_location_id_foreign FOREIGN KEY (location_id) REFERENCES public.locations(id) ON DELETE SET NULL;


--
-- Name: events events_organizer_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.events
    ADD CONSTRAINT events_organizer_id_foreign FOREIGN KEY (organizer_id) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: events events_season_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.events
    ADD CONSTRAINT events_season_id_foreign FOREIGN KEY (season_id) REFERENCES public.tournament_seasons(id) ON DELETE SET NULL;


--
-- Name: events events_tournament_mvp_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.events
    ADD CONSTRAINT events_tournament_mvp_user_id_foreign FOREIGN KEY (tournament_mvp_user_id) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: events events_trainer_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.events
    ADD CONSTRAINT events_trainer_user_id_foreign FOREIGN KEY (trainer_user_id) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: friendships friendships_friend_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.friendships
    ADD CONSTRAINT friendships_friend_id_foreign FOREIGN KEY (friend_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: friendships friendships_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.friendships
    ADD CONSTRAINT friendships_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: king_beach_standings king_beach_standings_group_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.king_beach_standings
    ADD CONSTRAINT king_beach_standings_group_id_foreign FOREIGN KEY (group_id) REFERENCES public.tournament_groups(id) ON DELETE CASCADE;


--
-- Name: king_beach_standings king_beach_standings_stage_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.king_beach_standings
    ADD CONSTRAINT king_beach_standings_stage_id_foreign FOREIGN KEY (stage_id) REFERENCES public.tournament_stages(id) ON DELETE CASCADE;


--
-- Name: king_beach_standings king_beach_standings_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.king_beach_standings
    ADD CONSTRAINT king_beach_standings_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: king_of_court_events king_of_court_events_challenger_team_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.king_of_court_events
    ADD CONSTRAINT king_of_court_events_challenger_team_id_foreign FOREIGN KEY (challenger_team_id) REFERENCES public.event_teams(id) ON DELETE SET NULL;


--
-- Name: king_of_court_events king_of_court_events_created_by_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.king_of_court_events
    ADD CONSTRAINT king_of_court_events_created_by_user_id_foreign FOREIGN KEY (created_by_user_id) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: king_of_court_events king_of_court_events_king_team_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.king_of_court_events
    ADD CONSTRAINT king_of_court_events_king_team_id_foreign FOREIGN KEY (king_team_id) REFERENCES public.event_teams(id) ON DELETE SET NULL;


--
-- Name: king_of_court_events king_of_court_events_stage_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.king_of_court_events
    ADD CONSTRAINT king_of_court_events_stage_id_foreign FOREIGN KEY (stage_id) REFERENCES public.tournament_stages(id) ON DELETE CASCADE;


--
-- Name: king_of_court_events king_of_court_events_team_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.king_of_court_events
    ADD CONSTRAINT king_of_court_events_team_id_foreign FOREIGN KEY (team_id) REFERENCES public.event_teams(id) ON DELETE SET NULL;


--
-- Name: leagues leagues_feeder_league_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.leagues
    ADD CONSTRAINT leagues_feeder_league_id_foreign FOREIGN KEY (feeder_league_id) REFERENCES public.leagues(id) ON DELETE SET NULL;


--
-- Name: leagues leagues_organizer_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.leagues
    ADD CONSTRAINT leagues_organizer_id_foreign FOREIGN KEY (organizer_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: location_courts location_courts_direction_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.location_courts
    ADD CONSTRAINT location_courts_direction_id_foreign FOREIGN KEY (direction_id) REFERENCES public.location_directions(id) ON DELETE CASCADE;


--
-- Name: location_directions location_directions_location_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.location_directions
    ADD CONSTRAINT location_directions_location_id_foreign FOREIGN KEY (location_id) REFERENCES public.locations(id) ON DELETE CASCADE;


--
-- Name: location_working_hours location_working_hours_direction_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.location_working_hours
    ADD CONSTRAINT location_working_hours_direction_id_foreign FOREIGN KEY (direction_id) REFERENCES public.location_directions(id) ON DELETE CASCADE;


--
-- Name: locations locations_city_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.locations
    ADD CONSTRAINT locations_city_id_foreign FOREIGN KEY (city_id) REFERENCES public.cities(id) ON DELETE SET NULL;


--
-- Name: locations locations_created_by_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.locations
    ADD CONSTRAINT locations_created_by_user_id_foreign FOREIGN KEY (created_by_user_id) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: locations locations_organizer_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.locations
    ADD CONSTRAINT locations_organizer_id_foreign FOREIGN KEY (organizer_id) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: locations locations_owner_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.locations
    ADD CONSTRAINT locations_owner_id_foreign FOREIGN KEY (owner_id) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: match_action_log match_action_log_match_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.match_action_log
    ADD CONSTRAINT match_action_log_match_id_foreign FOREIGN KEY (match_id) REFERENCES public.tournament_matches(id) ON DELETE CASCADE;


--
-- Name: match_action_log match_action_log_recorded_by_link_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.match_action_log
    ADD CONSTRAINT match_action_log_recorded_by_link_id_foreign FOREIGN KEY (recorded_by_link_id) REFERENCES public.broadcast_links(id) ON DELETE SET NULL;


--
-- Name: match_action_log match_action_log_recorded_by_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.match_action_log
    ADD CONSTRAINT match_action_log_recorded_by_user_id_foreign FOREIGN KEY (recorded_by_user_id) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: match_lineup_events match_lineup_events_in_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.match_lineup_events
    ADD CONSTRAINT match_lineup_events_in_user_id_foreign FOREIGN KEY (in_user_id) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: match_lineup_events match_lineup_events_match_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.match_lineup_events
    ADD CONSTRAINT match_lineup_events_match_id_foreign FOREIGN KEY (match_id) REFERENCES public.tournament_matches(id) ON DELETE CASCADE;


--
-- Name: match_lineup_events match_lineup_events_out_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.match_lineup_events
    ADD CONSTRAINT match_lineup_events_out_user_id_foreign FOREIGN KEY (out_user_id) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: match_lineup_events match_lineup_events_recorded_by_link_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.match_lineup_events
    ADD CONSTRAINT match_lineup_events_recorded_by_link_id_foreign FOREIGN KEY (recorded_by_link_id) REFERENCES public.broadcast_links(id) ON DELETE SET NULL;


--
-- Name: match_lineup_events match_lineup_events_recorded_by_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.match_lineup_events
    ADD CONSTRAINT match_lineup_events_recorded_by_user_id_foreign FOREIGN KEY (recorded_by_user_id) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: match_lineup_events match_lineup_events_team_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.match_lineup_events
    ADD CONSTRAINT match_lineup_events_team_id_foreign FOREIGN KEY (team_id) REFERENCES public.event_teams(id) ON DELETE CASCADE;


--
-- Name: match_player_stats match_player_stats_match_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.match_player_stats
    ADD CONSTRAINT match_player_stats_match_id_foreign FOREIGN KEY (match_id) REFERENCES public.tournament_matches(id) ON DELETE CASCADE;


--
-- Name: match_player_stats match_player_stats_team_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.match_player_stats
    ADD CONSTRAINT match_player_stats_team_id_foreign FOREIGN KEY (team_id) REFERENCES public.event_teams(id) ON DELETE CASCADE;


--
-- Name: match_player_stats match_player_stats_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.match_player_stats
    ADD CONSTRAINT match_player_stats_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: match_rally_events match_rally_events_assist_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.match_rally_events
    ADD CONSTRAINT match_rally_events_assist_user_id_foreign FOREIGN KEY (assist_user_id) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: match_rally_events match_rally_events_dig_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.match_rally_events
    ADD CONSTRAINT match_rally_events_dig_user_id_foreign FOREIGN KEY (dig_user_id) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: match_rally_events match_rally_events_match_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.match_rally_events
    ADD CONSTRAINT match_rally_events_match_id_foreign FOREIGN KEY (match_id) REFERENCES public.tournament_matches(id) ON DELETE CASCADE;


--
-- Name: match_rally_events match_rally_events_player_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.match_rally_events
    ADD CONSTRAINT match_rally_events_player_id_foreign FOREIGN KEY (player_id) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: match_rally_events match_rally_events_recorded_by_link_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.match_rally_events
    ADD CONSTRAINT match_rally_events_recorded_by_link_id_foreign FOREIGN KEY (recorded_by_link_id) REFERENCES public.broadcast_links(id) ON DELETE SET NULL;


--
-- Name: match_rally_events match_rally_events_recorded_by_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.match_rally_events
    ADD CONSTRAINT match_rally_events_recorded_by_user_id_foreign FOREIGN KEY (recorded_by_user_id) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: match_rally_events match_rally_events_stat_team_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.match_rally_events
    ADD CONSTRAINT match_rally_events_stat_team_id_foreign FOREIGN KEY (stat_team_id) REFERENCES public.event_teams(id) ON DELETE SET NULL;


--
-- Name: match_rally_events match_rally_events_team_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.match_rally_events
    ADD CONSTRAINT match_rally_events_team_id_foreign FOREIGN KEY (team_id) REFERENCES public.event_teams(id) ON DELETE CASCADE;


--
-- Name: match_serve_firsts match_serve_firsts_first_server_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.match_serve_firsts
    ADD CONSTRAINT match_serve_firsts_first_server_user_id_foreign FOREIGN KEY (first_server_user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: match_serve_firsts match_serve_firsts_match_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.match_serve_firsts
    ADD CONSTRAINT match_serve_firsts_match_id_foreign FOREIGN KEY (match_id) REFERENCES public.tournament_matches(id) ON DELETE CASCADE;


--
-- Name: match_serve_firsts match_serve_firsts_recorded_by_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.match_serve_firsts
    ADD CONSTRAINT match_serve_firsts_recorded_by_user_id_foreign FOREIGN KEY (recorded_by_user_id) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: match_serve_firsts match_serve_firsts_team_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.match_serve_firsts
    ADD CONSTRAINT match_serve_firsts_team_id_foreign FOREIGN KEY (team_id) REFERENCES public.event_teams(id) ON DELETE CASCADE;


--
-- Name: match_serve_marks match_serve_marks_match_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.match_serve_marks
    ADD CONSTRAINT match_serve_marks_match_id_foreign FOREIGN KEY (match_id) REFERENCES public.tournament_matches(id) ON DELETE CASCADE;


--
-- Name: match_serve_marks match_serve_marks_recorded_by_link_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.match_serve_marks
    ADD CONSTRAINT match_serve_marks_recorded_by_link_id_foreign FOREIGN KEY (recorded_by_link_id) REFERENCES public.broadcast_links(id) ON DELETE SET NULL;


--
-- Name: match_serve_marks match_serve_marks_recorded_by_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.match_serve_marks
    ADD CONSTRAINT match_serve_marks_recorded_by_user_id_foreign FOREIGN KEY (recorded_by_user_id) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: match_serve_marks match_serve_marks_team_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.match_serve_marks
    ADD CONSTRAINT match_serve_marks_team_id_foreign FOREIGN KEY (team_id) REFERENCES public.event_teams(id) ON DELETE CASCADE;


--
-- Name: match_set_lineups match_set_lineups_match_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.match_set_lineups
    ADD CONSTRAINT match_set_lineups_match_id_foreign FOREIGN KEY (match_id) REFERENCES public.tournament_matches(id) ON DELETE CASCADE;


--
-- Name: match_set_lineups match_set_lineups_recorded_by_link_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.match_set_lineups
    ADD CONSTRAINT match_set_lineups_recorded_by_link_id_foreign FOREIGN KEY (recorded_by_link_id) REFERENCES public.broadcast_links(id) ON DELETE SET NULL;


--
-- Name: match_set_lineups match_set_lineups_recorded_by_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.match_set_lineups
    ADD CONSTRAINT match_set_lineups_recorded_by_user_id_foreign FOREIGN KEY (recorded_by_user_id) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: match_set_lineups match_set_lineups_team_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.match_set_lineups
    ADD CONSTRAINT match_set_lineups_team_id_foreign FOREIGN KEY (team_id) REFERENCES public.event_teams(id) ON DELETE CASCADE;


--
-- Name: match_set_lineups match_set_lineups_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.match_set_lineups
    ADD CONSTRAINT match_set_lineups_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: match_set_starts match_set_starts_first_serve_team_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.match_set_starts
    ADD CONSTRAINT match_set_starts_first_serve_team_id_foreign FOREIGN KEY (first_serve_team_id) REFERENCES public.event_teams(id) ON DELETE SET NULL;


--
-- Name: match_set_starts match_set_starts_match_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.match_set_starts
    ADD CONSTRAINT match_set_starts_match_id_foreign FOREIGN KEY (match_id) REFERENCES public.tournament_matches(id) ON DELETE CASCADE;


--
-- Name: match_set_starts match_set_starts_recorded_by_link_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.match_set_starts
    ADD CONSTRAINT match_set_starts_recorded_by_link_id_foreign FOREIGN KEY (recorded_by_link_id) REFERENCES public.broadcast_links(id) ON DELETE SET NULL;


--
-- Name: match_set_starts match_set_starts_recorded_by_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.match_set_starts
    ADD CONSTRAINT match_set_starts_recorded_by_user_id_foreign FOREIGN KEY (recorded_by_user_id) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: max_bindings max_bindings_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.max_bindings
    ADD CONSTRAINT max_bindings_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: occurrence_waitlist occurrence_waitlist_occurrence_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.occurrence_waitlist
    ADD CONSTRAINT occurrence_waitlist_occurrence_id_foreign FOREIGN KEY (occurrence_id) REFERENCES public.event_occurrences(id) ON DELETE CASCADE;


--
-- Name: occurrence_waitlist occurrence_waitlist_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.occurrence_waitlist
    ADD CONSTRAINT occurrence_waitlist_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: organizer_requests organizer_requests_reviewed_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.organizer_requests
    ADD CONSTRAINT organizer_requests_reviewed_by_foreign FOREIGN KEY (reviewed_by) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: organizer_requests organizer_requests_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.organizer_requests
    ADD CONSTRAINT organizer_requests_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: organizer_staff organizer_staff_organizer_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.organizer_staff
    ADD CONSTRAINT organizer_staff_organizer_id_foreign FOREIGN KEY (organizer_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: organizer_staff organizer_staff_staff_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.organizer_staff
    ADD CONSTRAINT organizer_staff_staff_user_id_foreign FOREIGN KEY (staff_user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: organizer_subscriptions organizer_subscriptions_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.organizer_subscriptions
    ADD CONSTRAINT organizer_subscriptions_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: organizer_widgets organizer_widgets_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.organizer_widgets
    ADD CONSTRAINT organizer_widgets_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: payment_late_marks payment_late_marks_event_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.payment_late_marks
    ADD CONSTRAINT payment_late_marks_event_id_foreign FOREIGN KEY (event_id) REFERENCES public.events(id) ON DELETE SET NULL;


--
-- Name: payment_late_marks payment_late_marks_organizer_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.payment_late_marks
    ADD CONSTRAINT payment_late_marks_organizer_id_foreign FOREIGN KEY (organizer_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: payment_late_marks payment_late_marks_payment_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.payment_late_marks
    ADD CONSTRAINT payment_late_marks_payment_id_foreign FOREIGN KEY (payment_id) REFERENCES public.payments(id) ON DELETE CASCADE;


--
-- Name: payment_late_marks payment_late_marks_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.payment_late_marks
    ADD CONSTRAINT payment_late_marks_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: payment_settings payment_settings_organizer_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.payment_settings
    ADD CONSTRAINT payment_settings_organizer_id_foreign FOREIGN KEY (organizer_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: payments payments_court_booking_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.payments
    ADD CONSTRAINT payments_court_booking_id_foreign FOREIGN KEY (court_booking_id) REFERENCES public.court_bookings(id) ON DELETE SET NULL;


--
-- Name: payments payments_organizer_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.payments
    ADD CONSTRAINT payments_organizer_id_foreign FOREIGN KEY (organizer_id) REFERENCES public.users(id);


--
-- Name: payments payments_team_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.payments
    ADD CONSTRAINT payments_team_id_foreign FOREIGN KEY (team_id) REFERENCES public.event_teams(id) ON DELETE SET NULL;


--
-- Name: payments payments_team_member_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.payments
    ADD CONSTRAINT payments_team_member_id_foreign FOREIGN KEY (team_member_id) REFERENCES public.event_team_members(id) ON DELETE SET NULL;


--
-- Name: payments payments_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.payments
    ADD CONSTRAINT payments_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id);


--
-- Name: player_career_stats player_career_stats_main_partner_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.player_career_stats
    ADD CONSTRAINT player_career_stats_main_partner_id_foreign FOREIGN KEY (main_partner_id) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: player_career_stats player_career_stats_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.player_career_stats
    ADD CONSTRAINT player_career_stats_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: player_follows player_follows_followed_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.player_follows
    ADD CONSTRAINT player_follows_followed_user_id_foreign FOREIGN KEY (followed_user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: player_follows player_follows_follower_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.player_follows
    ADD CONSTRAINT player_follows_follower_user_id_foreign FOREIGN KEY (follower_user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: player_opponent_stats player_opponent_stats_opponent_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.player_opponent_stats
    ADD CONSTRAINT player_opponent_stats_opponent_id_foreign FOREIGN KEY (opponent_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: player_opponent_stats player_opponent_stats_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.player_opponent_stats
    ADD CONSTRAINT player_opponent_stats_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: player_pair_stats player_pair_stats_player1_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.player_pair_stats
    ADD CONSTRAINT player_pair_stats_player1_id_foreign FOREIGN KEY (player1_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: player_pair_stats player_pair_stats_player2_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.player_pair_stats
    ADD CONSTRAINT player_pair_stats_player2_id_foreign FOREIGN KEY (player2_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: player_rating_history player_rating_history_event_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.player_rating_history
    ADD CONSTRAINT player_rating_history_event_id_foreign FOREIGN KEY (event_id) REFERENCES public.events(id) ON DELETE SET NULL;


--
-- Name: player_rating_history player_rating_history_match_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.player_rating_history
    ADD CONSTRAINT player_rating_history_match_id_foreign FOREIGN KEY (match_id) REFERENCES public.tournament_matches(id) ON DELETE SET NULL;


--
-- Name: player_rating_history player_rating_history_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.player_rating_history
    ADD CONSTRAINT player_rating_history_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: player_rating_recalcs player_rating_recalcs_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.player_rating_recalcs
    ADD CONSTRAINT player_rating_recalcs_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: player_rating_snapshots player_rating_snapshots_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.player_rating_snapshots
    ADD CONSTRAINT player_rating_snapshots_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: player_tournament_stats player_tournament_stats_event_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.player_tournament_stats
    ADD CONSTRAINT player_tournament_stats_event_id_foreign FOREIGN KEY (event_id) REFERENCES public.events(id) ON DELETE CASCADE;


--
-- Name: player_tournament_stats player_tournament_stats_occurrence_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.player_tournament_stats
    ADD CONSTRAINT player_tournament_stats_occurrence_id_foreign FOREIGN KEY (occurrence_id) REFERENCES public.event_occurrences(id) ON DELETE SET NULL;


--
-- Name: player_tournament_stats player_tournament_stats_team_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.player_tournament_stats
    ADD CONSTRAINT player_tournament_stats_team_id_foreign FOREIGN KEY (team_id) REFERENCES public.event_teams(id) ON DELETE CASCADE;


--
-- Name: player_tournament_stats player_tournament_stats_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.player_tournament_stats
    ADD CONSTRAINT player_tournament_stats_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: premium_auto_bookings premium_auto_bookings_event_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.premium_auto_bookings
    ADD CONSTRAINT premium_auto_bookings_event_id_foreign FOREIGN KEY (event_id) REFERENCES public.events(id) ON DELETE CASCADE;


--
-- Name: premium_auto_bookings premium_auto_bookings_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.premium_auto_bookings
    ADD CONSTRAINT premium_auto_bookings_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: premium_subscriptions premium_subscriptions_referred_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.premium_subscriptions
    ADD CONSTRAINT premium_subscriptions_referred_by_foreign FOREIGN KEY (referred_by) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: premium_subscriptions premium_subscriptions_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.premium_subscriptions
    ADD CONSTRAINT premium_subscriptions_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: profile_visits profile_visits_profile_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.profile_visits
    ADD CONSTRAINT profile_visits_profile_user_id_foreign FOREIGN KEY (profile_user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: profile_visits profile_visits_visitor_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.profile_visits
    ADD CONSTRAINT profile_visits_visitor_user_id_foreign FOREIGN KEY (visitor_user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: promotion_history promotion_history_from_division_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.promotion_history
    ADD CONSTRAINT promotion_history_from_division_id_foreign FOREIGN KEY (from_division_id) REFERENCES public.tournament_leagues(id) ON DELETE SET NULL;


--
-- Name: promotion_history promotion_history_from_league_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.promotion_history
    ADD CONSTRAINT promotion_history_from_league_id_foreign FOREIGN KEY (from_league_id) REFERENCES public.leagues(id) ON DELETE SET NULL;


--
-- Name: promotion_history promotion_history_league_team_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.promotion_history
    ADD CONSTRAINT promotion_history_league_team_id_foreign FOREIGN KEY (league_team_id) REFERENCES public.tournament_league_teams(id) ON DELETE CASCADE;


--
-- Name: promotion_history promotion_history_occurrence_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.promotion_history
    ADD CONSTRAINT promotion_history_occurrence_id_foreign FOREIGN KEY (occurrence_id) REFERENCES public.event_occurrences(id) ON DELETE SET NULL;


--
-- Name: promotion_history promotion_history_season_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.promotion_history
    ADD CONSTRAINT promotion_history_season_id_foreign FOREIGN KEY (season_id) REFERENCES public.tournament_seasons(id) ON DELETE CASCADE;


--
-- Name: promotion_history promotion_history_team_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.promotion_history
    ADD CONSTRAINT promotion_history_team_id_foreign FOREIGN KEY (team_id) REFERENCES public.event_teams(id) ON DELETE SET NULL;


--
-- Name: promotion_history promotion_history_to_division_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.promotion_history
    ADD CONSTRAINT promotion_history_to_division_id_foreign FOREIGN KEY (to_division_id) REFERENCES public.tournament_leagues(id) ON DELETE SET NULL;


--
-- Name: promotion_history promotion_history_to_league_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.promotion_history
    ADD CONSTRAINT promotion_history_to_league_id_foreign FOREIGN KEY (to_league_id) REFERENCES public.leagues(id) ON DELETE SET NULL;


--
-- Name: promotion_history promotion_history_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.promotion_history
    ADD CONSTRAINT promotion_history_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: rental_clients rental_clients_owner_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.rental_clients
    ADD CONSTRAINT rental_clients_owner_id_foreign FOREIGN KEY (owner_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: rental_widgets rental_widgets_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.rental_widgets
    ADD CONSTRAINT rental_widgets_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: school_trainer_rates school_trainer_rates_created_by_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.school_trainer_rates
    ADD CONSTRAINT school_trainer_rates_created_by_user_id_foreign FOREIGN KEY (created_by_user_id) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: school_trainer_rates school_trainer_rates_school_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.school_trainer_rates
    ADD CONSTRAINT school_trainer_rates_school_id_foreign FOREIGN KEY (school_id) REFERENCES public.volleyball_schools(id) ON DELETE CASCADE;


--
-- Name: school_trainer_rates school_trainer_rates_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.school_trainer_rates
    ADD CONSTRAINT school_trainer_rates_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: school_trainers school_trainers_invited_by_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.school_trainers
    ADD CONSTRAINT school_trainers_invited_by_user_id_foreign FOREIGN KEY (invited_by_user_id) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: school_trainers school_trainers_school_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.school_trainers
    ADD CONSTRAINT school_trainers_school_id_foreign FOREIGN KEY (school_id) REFERENCES public.volleyball_schools(id) ON DELETE CASCADE;


--
-- Name: school_trainers school_trainers_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.school_trainers
    ADD CONSTRAINT school_trainers_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: staff_logs staff_logs_organizer_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.staff_logs
    ADD CONSTRAINT staff_logs_organizer_id_foreign FOREIGN KEY (organizer_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: staff_logs staff_logs_staff_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.staff_logs
    ADD CONSTRAINT staff_logs_staff_user_id_foreign FOREIGN KEY (staff_user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: subscription_auto_bookings subscription_auto_bookings_event_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.subscription_auto_bookings
    ADD CONSTRAINT subscription_auto_bookings_event_id_foreign FOREIGN KEY (event_id) REFERENCES public.events(id) ON DELETE CASCADE;


--
-- Name: subscription_auto_bookings subscription_auto_bookings_subscription_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.subscription_auto_bookings
    ADD CONSTRAINT subscription_auto_bookings_subscription_id_foreign FOREIGN KEY (subscription_id) REFERENCES public.subscriptions(id) ON DELETE CASCADE;


--
-- Name: subscription_auto_bookings subscription_auto_bookings_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.subscription_auto_bookings
    ADD CONSTRAINT subscription_auto_bookings_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: subscription_templates subscription_templates_organizer_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.subscription_templates
    ADD CONSTRAINT subscription_templates_organizer_id_foreign FOREIGN KEY (organizer_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: subscription_usages subscription_usages_subscription_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.subscription_usages
    ADD CONSTRAINT subscription_usages_subscription_id_foreign FOREIGN KEY (subscription_id) REFERENCES public.subscriptions(id) ON DELETE CASCADE;


--
-- Name: subscriptions subscriptions_organizer_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.subscriptions
    ADD CONSTRAINT subscriptions_organizer_id_foreign FOREIGN KEY (organizer_id) REFERENCES public.users(id);


--
-- Name: subscriptions subscriptions_template_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.subscriptions
    ADD CONSTRAINT subscriptions_template_id_foreign FOREIGN KEY (template_id) REFERENCES public.subscription_templates(id);


--
-- Name: subscriptions subscriptions_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.subscriptions
    ADD CONSTRAINT subscriptions_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: team_substitutions team_substitutions_league_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.team_substitutions
    ADD CONSTRAINT team_substitutions_league_id_foreign FOREIGN KEY (league_id) REFERENCES public.tournament_leagues(id) ON DELETE CASCADE;


--
-- Name: team_substitutions team_substitutions_occurrence_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.team_substitutions
    ADD CONSTRAINT team_substitutions_occurrence_id_foreign FOREIGN KEY (occurrence_id) REFERENCES public.event_occurrences(id) ON DELETE CASCADE;


--
-- Name: team_substitutions team_substitutions_original_player_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.team_substitutions
    ADD CONSTRAINT team_substitutions_original_player_id_foreign FOREIGN KEY (original_player_id) REFERENCES public.users(id);


--
-- Name: team_substitutions team_substitutions_substitute_player_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.team_substitutions
    ADD CONSTRAINT team_substitutions_substitute_player_id_foreign FOREIGN KEY (substitute_player_id) REFERENCES public.users(id);


--
-- Name: team_substitutions team_substitutions_team_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.team_substitutions
    ADD CONSTRAINT team_substitutions_team_id_foreign FOREIGN KEY (team_id) REFERENCES public.event_teams(id) ON DELETE CASCADE;


--
-- Name: tournament_group_teams tournament_group_teams_group_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tournament_group_teams
    ADD CONSTRAINT tournament_group_teams_group_id_foreign FOREIGN KEY (group_id) REFERENCES public.tournament_groups(id) ON DELETE CASCADE;


--
-- Name: tournament_group_teams tournament_group_teams_team_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tournament_group_teams
    ADD CONSTRAINT tournament_group_teams_team_id_foreign FOREIGN KEY (team_id) REFERENCES public.event_teams(id) ON DELETE CASCADE;


--
-- Name: tournament_groups tournament_groups_stage_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tournament_groups
    ADD CONSTRAINT tournament_groups_stage_id_foreign FOREIGN KEY (stage_id) REFERENCES public.tournament_stages(id) ON DELETE CASCADE;


--
-- Name: tournament_league_teams tournament_league_teams_league_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tournament_league_teams
    ADD CONSTRAINT tournament_league_teams_league_id_foreign FOREIGN KEY (league_id) REFERENCES public.tournament_leagues(id) ON DELETE CASCADE;


--
-- Name: tournament_league_teams tournament_league_teams_team_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tournament_league_teams
    ADD CONSTRAINT tournament_league_teams_team_id_foreign FOREIGN KEY (team_id) REFERENCES public.event_teams(id) ON DELETE SET NULL;


--
-- Name: tournament_league_teams tournament_league_teams_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tournament_league_teams
    ADD CONSTRAINT tournament_league_teams_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: tournament_leagues tournament_leagues_season_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tournament_leagues
    ADD CONSTRAINT tournament_leagues_season_id_foreign FOREIGN KEY (season_id) REFERENCES public.tournament_seasons(id) ON DELETE CASCADE;


--
-- Name: tournament_matches tournament_matches_court_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tournament_matches
    ADD CONSTRAINT tournament_matches_court_id_foreign FOREIGN KEY (court_id) REFERENCES public.event_courts(id) ON DELETE SET NULL;


--
-- Name: tournament_matches tournament_matches_group_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tournament_matches
    ADD CONSTRAINT tournament_matches_group_id_foreign FOREIGN KEY (group_id) REFERENCES public.tournament_groups(id) ON DELETE SET NULL;


--
-- Name: tournament_matches tournament_matches_loser_next_match_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tournament_matches
    ADD CONSTRAINT tournament_matches_loser_next_match_id_foreign FOREIGN KEY (loser_next_match_id) REFERENCES public.tournament_matches(id) ON DELETE SET NULL;


--
-- Name: tournament_matches tournament_matches_next_match_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tournament_matches
    ADD CONSTRAINT tournament_matches_next_match_id_foreign FOREIGN KEY (next_match_id) REFERENCES public.tournament_matches(id) ON DELETE SET NULL;


--
-- Name: tournament_matches tournament_matches_scored_by_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tournament_matches
    ADD CONSTRAINT tournament_matches_scored_by_user_id_foreign FOREIGN KEY (scored_by_user_id) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: tournament_matches tournament_matches_stage_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tournament_matches
    ADD CONSTRAINT tournament_matches_stage_id_foreign FOREIGN KEY (stage_id) REFERENCES public.tournament_stages(id) ON DELETE CASCADE;


--
-- Name: tournament_matches tournament_matches_team_away_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tournament_matches
    ADD CONSTRAINT tournament_matches_team_away_id_foreign FOREIGN KEY (team_away_id) REFERENCES public.event_teams(id) ON DELETE SET NULL;


--
-- Name: tournament_matches tournament_matches_team_home_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tournament_matches
    ADD CONSTRAINT tournament_matches_team_home_id_foreign FOREIGN KEY (team_home_id) REFERENCES public.event_teams(id) ON DELETE SET NULL;


--
-- Name: tournament_matches tournament_matches_winner_team_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tournament_matches
    ADD CONSTRAINT tournament_matches_winner_team_id_foreign FOREIGN KEY (winner_team_id) REFERENCES public.event_teams(id) ON DELETE SET NULL;


--
-- Name: tournament_season_events tournament_season_events_event_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tournament_season_events
    ADD CONSTRAINT tournament_season_events_event_id_foreign FOREIGN KEY (event_id) REFERENCES public.events(id) ON DELETE CASCADE;


--
-- Name: tournament_season_events tournament_season_events_league_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tournament_season_events
    ADD CONSTRAINT tournament_season_events_league_id_foreign FOREIGN KEY (league_id) REFERENCES public.tournament_leagues(id) ON DELETE CASCADE;


--
-- Name: tournament_season_events tournament_season_events_occurrence_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tournament_season_events
    ADD CONSTRAINT tournament_season_events_occurrence_id_foreign FOREIGN KEY (occurrence_id) REFERENCES public.event_occurrences(id) ON DELETE SET NULL;


--
-- Name: tournament_season_events tournament_season_events_season_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tournament_season_events
    ADD CONSTRAINT tournament_season_events_season_id_foreign FOREIGN KEY (season_id) REFERENCES public.tournament_seasons(id) ON DELETE CASCADE;


--
-- Name: tournament_season_stats tournament_season_stats_league_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tournament_season_stats
    ADD CONSTRAINT tournament_season_stats_league_id_foreign FOREIGN KEY (league_id) REFERENCES public.tournament_leagues(id) ON DELETE CASCADE;


--
-- Name: tournament_season_stats tournament_season_stats_season_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tournament_season_stats
    ADD CONSTRAINT tournament_season_stats_season_id_foreign FOREIGN KEY (season_id) REFERENCES public.tournament_seasons(id) ON DELETE CASCADE;


--
-- Name: tournament_season_stats tournament_season_stats_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tournament_season_stats
    ADD CONSTRAINT tournament_season_stats_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: tournament_seasons tournament_seasons_league_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tournament_seasons
    ADD CONSTRAINT tournament_seasons_league_id_foreign FOREIGN KEY (league_id) REFERENCES public.leagues(id) ON DELETE SET NULL;


--
-- Name: tournament_seasons tournament_seasons_organizer_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tournament_seasons
    ADD CONSTRAINT tournament_seasons_organizer_id_foreign FOREIGN KEY (organizer_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: tournament_stages tournament_stages_event_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tournament_stages
    ADD CONSTRAINT tournament_stages_event_id_foreign FOREIGN KEY (event_id) REFERENCES public.events(id) ON DELETE CASCADE;


--
-- Name: tournament_stages tournament_stages_occurrence_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tournament_stages
    ADD CONSTRAINT tournament_stages_occurrence_id_foreign FOREIGN KEY (occurrence_id) REFERENCES public.event_occurrences(id) ON DELETE SET NULL;


--
-- Name: tournament_standings tournament_standings_group_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tournament_standings
    ADD CONSTRAINT tournament_standings_group_id_foreign FOREIGN KEY (group_id) REFERENCES public.tournament_groups(id) ON DELETE SET NULL;


--
-- Name: tournament_standings tournament_standings_stage_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tournament_standings
    ADD CONSTRAINT tournament_standings_stage_id_foreign FOREIGN KEY (stage_id) REFERENCES public.tournament_stages(id) ON DELETE CASCADE;


--
-- Name: tournament_standings tournament_standings_team_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tournament_standings
    ADD CONSTRAINT tournament_standings_team_id_foreign FOREIGN KEY (team_id) REFERENCES public.event_teams(id) ON DELETE CASCADE;


--
-- Name: tournament_tiebreaker_sets tournament_tiebreaker_sets_group_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tournament_tiebreaker_sets
    ADD CONSTRAINT tournament_tiebreaker_sets_group_id_foreign FOREIGN KEY (group_id) REFERENCES public.tournament_groups(id) ON DELETE CASCADE;


--
-- Name: tournament_tiebreaker_sets tournament_tiebreaker_sets_resolved_by_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tournament_tiebreaker_sets
    ADD CONSTRAINT tournament_tiebreaker_sets_resolved_by_user_id_foreign FOREIGN KEY (resolved_by_user_id) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: tournament_tiebreaker_sets tournament_tiebreaker_sets_stage_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tournament_tiebreaker_sets
    ADD CONSTRAINT tournament_tiebreaker_sets_stage_id_foreign FOREIGN KEY (stage_id) REFERENCES public.tournament_stages(id) ON DELETE CASCADE;


--
-- Name: tournament_tiebreakers tournament_tiebreakers_group_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tournament_tiebreakers
    ADD CONSTRAINT tournament_tiebreakers_group_id_foreign FOREIGN KEY (group_id) REFERENCES public.tournament_groups(id) ON DELETE CASCADE;


--
-- Name: tournament_tiebreakers tournament_tiebreakers_match_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tournament_tiebreakers
    ADD CONSTRAINT tournament_tiebreakers_match_id_foreign FOREIGN KEY (match_id) REFERENCES public.tournament_matches(id) ON DELETE SET NULL;


--
-- Name: tournament_tiebreakers tournament_tiebreakers_resolved_by_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tournament_tiebreakers
    ADD CONSTRAINT tournament_tiebreakers_resolved_by_user_id_foreign FOREIGN KEY (resolved_by_user_id) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: tournament_tiebreakers tournament_tiebreakers_stage_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tournament_tiebreakers
    ADD CONSTRAINT tournament_tiebreakers_stage_id_foreign FOREIGN KEY (stage_id) REFERENCES public.tournament_stages(id) ON DELETE CASCADE;


--
-- Name: tournament_tiebreakers tournament_tiebreakers_team_a_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tournament_tiebreakers
    ADD CONSTRAINT tournament_tiebreakers_team_a_id_foreign FOREIGN KEY (team_a_id) REFERENCES public.event_teams(id) ON DELETE CASCADE;


--
-- Name: tournament_tiebreakers tournament_tiebreakers_team_b_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tournament_tiebreakers
    ADD CONSTRAINT tournament_tiebreakers_team_b_id_foreign FOREIGN KEY (team_b_id) REFERENCES public.event_teams(id) ON DELETE CASCADE;


--
-- Name: tournament_tiebreakers tournament_tiebreakers_winner_team_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.tournament_tiebreakers
    ADD CONSTRAINT tournament_tiebreakers_winner_team_id_foreign FOREIGN KEY (winner_team_id) REFERENCES public.event_teams(id) ON DELETE SET NULL;


--
-- Name: trainer_profiles trainer_profiles_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.trainer_profiles
    ADD CONSTRAINT trainer_profiles_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: trainer_ratings trainer_ratings_occurrence_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.trainer_ratings
    ADD CONSTRAINT trainer_ratings_occurrence_id_foreign FOREIGN KEY (occurrence_id) REFERENCES public.event_occurrences(id) ON DELETE CASCADE;


--
-- Name: trainer_ratings trainer_ratings_rater_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.trainer_ratings
    ADD CONSTRAINT trainer_ratings_rater_user_id_foreign FOREIGN KEY (rater_user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: trainer_ratings trainer_ratings_trainer_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.trainer_ratings
    ADD CONSTRAINT trainer_ratings_trainer_user_id_foreign FOREIGN KEY (trainer_user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: upcoming_block_stats upcoming_block_stats_event_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.upcoming_block_stats
    ADD CONSTRAINT upcoming_block_stats_event_id_foreign FOREIGN KEY (event_id) REFERENCES public.events(id) ON DELETE CASCADE;


--
-- Name: upcoming_dismissals upcoming_dismissals_event_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.upcoming_dismissals
    ADD CONSTRAINT upcoming_dismissals_event_id_foreign FOREIGN KEY (event_id) REFERENCES public.events(id) ON DELETE CASCADE;


--
-- Name: upcoming_dismissals upcoming_dismissals_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.upcoming_dismissals
    ADD CONSTRAINT upcoming_dismissals_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: user_beach_zones user_beach_zones_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.user_beach_zones
    ADD CONSTRAINT user_beach_zones_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: user_classic_positions user_classic_positions_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.user_classic_positions
    ADD CONSTRAINT user_classic_positions_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: user_consents user_consents_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.user_consents
    ADD CONSTRAINT user_consents_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: user_level_votes user_level_votes_target_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.user_level_votes
    ADD CONSTRAINT user_level_votes_target_id_foreign FOREIGN KEY (target_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: user_level_votes user_level_votes_voter_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.user_level_votes
    ADD CONSTRAINT user_level_votes_voter_id_foreign FOREIGN KEY (voter_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: user_notification_channels user_notification_channels_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.user_notification_channels
    ADD CONSTRAINT user_notification_channels_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: user_notifications user_notifications_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.user_notifications
    ADD CONSTRAINT user_notifications_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: user_play_likes user_play_likes_liker_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.user_play_likes
    ADD CONSTRAINT user_play_likes_liker_id_foreign FOREIGN KEY (liker_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: user_play_likes user_play_likes_target_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.user_play_likes
    ADD CONSTRAINT user_play_likes_target_id_foreign FOREIGN KEY (target_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: user_restrictions user_restrictions_created_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.user_restrictions
    ADD CONSTRAINT user_restrictions_created_by_foreign FOREIGN KEY (created_by) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: user_restrictions user_restrictions_organizer_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.user_restrictions
    ADD CONSTRAINT user_restrictions_organizer_id_foreign FOREIGN KEY (organizer_id) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: user_restrictions user_restrictions_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.user_restrictions
    ADD CONSTRAINT user_restrictions_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: user_team_members user_team_members_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.user_team_members
    ADD CONSTRAINT user_team_members_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: user_team_members user_team_members_user_team_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.user_team_members
    ADD CONSTRAINT user_team_members_user_team_id_foreign FOREIGN KEY (user_team_id) REFERENCES public.user_teams(id) ON DELETE CASCADE;


--
-- Name: user_teams user_teams_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.user_teams
    ADD CONSTRAINT user_teams_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: users users_avatar_media_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.users
    ADD CONSTRAINT users_avatar_media_id_foreign FOREIGN KEY (avatar_media_id) REFERENCES public.media(id) ON DELETE SET NULL;


--
-- Name: users users_brand_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.users
    ADD CONSTRAINT users_brand_id_foreign FOREIGN KEY (brand_id) REFERENCES public.brands(id) ON DELETE SET NULL;


--
-- Name: users users_city_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.users
    ADD CONSTRAINT users_city_id_foreign FOREIGN KEY (city_id) REFERENCES public.cities(id);


--
-- Name: users users_created_by_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.users
    ADD CONSTRAINT users_created_by_user_id_foreign FOREIGN KEY (created_by_user_id) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: virtual_wallets virtual_wallets_organizer_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.virtual_wallets
    ADD CONSTRAINT virtual_wallets_organizer_id_foreign FOREIGN KEY (organizer_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: virtual_wallets virtual_wallets_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.virtual_wallets
    ADD CONSTRAINT virtual_wallets_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: volleyball_schools volleyball_schools_organizer_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.volleyball_schools
    ADD CONSTRAINT volleyball_schools_organizer_id_foreign FOREIGN KEY (organizer_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: wallet_transactions wallet_transactions_wallet_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.wallet_transactions
    ADD CONSTRAINT wallet_transactions_wallet_id_foreign FOREIGN KEY (wallet_id) REFERENCES public.virtual_wallets(id) ON DELETE CASCADE;


--
-- PostgreSQL database dump complete
--


--
-- PostgreSQL database dump
--


-- Dumped from database version 16.16 (Ubuntu 16.16-0ubuntu0.24.04.1)
-- Dumped by pg_dump version 17.12 (Debian 17.12-0+deb13u1)

SET statement_timeout = 0;
SET lock_timeout = 0;
SET idle_in_transaction_session_timeout = 0;
SET transaction_timeout = 0;
SET client_encoding = 'UTF8';
SET standard_conforming_strings = on;
SELECT pg_catalog.set_config('search_path', '', false);
SET check_function_bodies = false;
SET xmloption = content;
SET client_min_messages = warning;
SET row_security = off;

--
-- Data for Name: migrations; Type: TABLE DATA; Schema: public; Owner: -
--

COPY public.migrations (id, migration, batch) FROM stdin;
1	0001_01_01_000000_create_users_table	1
2	0001_01_01_000001_create_cache_table	1
3	0001_01_01_000002_create_jobs_table	1
4	2026_01_04_095238_add_two_factor_columns_to_users_table	1
5	2026_01_04_095246_create_personal_access_tokens_table	1
6	2026_01_04_101044_add_telegram_fields_to_users_table	2
7	2026_01_04_112113_add_profile_fields_to_users_table	3
8	2026_01_04_152221_add_vk_id_to_users_table	4
9	2026_01_04_165335_add_vk_fields_to_users_table	5
10	2026_01_04_xxxxxx_add_vk_fields_to_users_table	6
11	2026_01_04_195100_create_events_table	7
12	2026_01_04_195152_create_event_registrations_table	7
13	2026_01_04_201042_add_requirements_to_events_table	8
14	2026_01_04_201224_add_player_levels_to_users_table	9
15	2026_01_05_134633_add_birth_date_and_beach_universal_to_users_table	10
16	2026_01_05_140337_create_user_classic_positions_table	11
17	2026_01_05_140549_create_user_beach_zones_table	11
18	2026_01_05_165905_create_cities_table	12
19	2026_01_05_170138_add_city_id_to_users_table	12
21	2026_01_05_171952_fix_cities_add_name_and_region	13
22	2026_01_05_172114_fix_users_add_city_id	13
23	2026_01_05_174428_create_organizer_requests_table	14
24	2026_01_05_175326_add_organizer_id_to_events_table	15
25	2026_01_05_175351_create_organizer_staff_table	15
26	2026_01_05_XXXXXX_add_organizer_id_to_events_table	15
27	2026_01_05_181002_fix_organizer_staff_add_columns	16
28	2026_01_05_181546_fix_organizer_requests_add_columns	17
29	2026_01_05_182035_add_role_to_users_table	18
32	2026_01_05_224329_add_gender_and_height_to_users_table	19
33	2026_01_08_170238_create_account_link_codes_table	20
34	2026_01_08_170422_create_account_links_table	20
36	2026_01_08_191514_create_account_link_audits_table	21
37	2026_01_11_075401_add_soft_deletes_to_users_table	22
38	2026_01_11_075734_create_admin_audits_table	22
39	2026_01_11_093000_fix_admin_audits_add_admin_user_id	23
40	2026_01_11_094901_fix_admin_audits_admin_user_id	24
41	2026_01_11_095452_fix_admin_audits_admin_user_id	25
42	2026_01_11_190014_add_yandex_fields_to_users_table	26
43	2026_01_11_203128_add_yandex_id_to_users_table	27
44	2026_01_11_210540_add_yandex_fields_to_users_table	28
45	2026_01_12_100551_fix_user_fk_delete_rules_for_purge	29
46	2026_01_13_000001_add_provider_phones_to_users_table	30
47	2026_01_18_065802_create_media_table	31
48	2026_01_19_193935_create_user_restrictions_table	32
49	2026_01_19_211726_add_starts_at_to_events_table	33
50	2026_01_25_1334_create_account_delete_requests_table	34
51	2026_01_25_2203_add_allow_user_contact_to_users_table	35
52	2026_01_25_210000_create_locations_table	36
53	2026_01_25_210100_alter_events_add_scheduler_fields	36
54	2026_01_25_210200_create_event_registrations_table	36
55	2026_01_25_210200_create_locations_table	36
56	2026_01_25_210210_alter_events_add_scheduler_fields	36
57	2026_01_25_999999_fix_events_timezones	37
58	2026_01_27_120810_add_extended_fields_to_locations_table	38
59	2026_01_27_000001_create_event_templates_table	39
60	2026_01_27_192030_add_user_id_to_event_templates_table	40
61	2026_01_29_101130_create_event_game_settings_table	41
62	2026_01_29_105322_add_level_max_columns_to_events_table	42
63	2026_01_29_150000_drop_legacy_columns_from_events_table	43
64	2026_01_29_160000_add_position_to_event_registrations_table	44
65	2026_01_29_194620_add_gender_policy_to_event_game_settings_table	45
66	2026_01_29_210000_add_gender_policy_to_event_game_settings_table	46
67	2026_01_30_050609_backfill_gender_policy_from_legacy_in_event_game_settings	47
68	2026_02_01_000001_add_cancel_fields_to_event_registrations_table	48
69	2026_02_01_876345_add_cancelled_at_to_event_registrations	49
70	2026_02_01_114038_add_event_cancelled_at_index_to_event_registrations_table	50
71	2026_02_01_000001_create_event_occurrences_table	51
72	2026_02_01_000002_add_occurrence_id_to_event_registrations	51
74	2026_02_02_000003_drop_old_unique_event_user_on_event_registrations	52
75	2026_02_02_142424_add_timezone_to_users_table	53
76	2026_02_02_161711_add_timezone_to_users_table	54
77	2026_02_03_062918_alter_cities_add_geo_fields	55
78	2026_02_08_080400_add_private_fields_to_events_table	56
79	2026_02_09_061708_add_trainer_user_id_to_events_table	57
80	2026_02_15_095057_add_registration_fields_to_events_table	58
81	2026_02_15_000001_add_snapshots_to_event_occurrences	59
82	2026_02_15_000002_backfill_occurrence_snapshots	60
83	2026_02_16_073238_patch_event_occurrences_snapshot_timestamptz	61
84	2026_02_16_073338_backfill_event_occurrences_snapshot_nullable_fields	61
85	2026_02_17_085440_add_age_policy_and_is_snow_to_events_table	62
86	2026_02_17_085515_add_age_policy_and_is_snow_to_event_occurrences_table	62
88	2026_02_18_152017_add_reminder_and_visibility_flags_to_events_table	63
89	2026_02_18_152053_add_reminder_and_visibility_flags_to_event_occurrences_table	63
90	2026_02_18_153536_create_notification_deliveries_table	64
91	2026_02_20_263127_update_locations_for_cities_and_texts	65
92	2026_02_20_125303_backfill_locations_city_id_from_city	66
93	2026_02_20_130309_normalize_locations_city_id_to_best_city	67
94	2026_02_20_131117_drop_city_string_from_locations	68
95	2026_02_23_094153_add_description_html_to_events_table	69
96	2026_02_27_051538_add_duration_sec_to_events_table	70
97	2026_02_27_051613_add_duration_sec_to_event_occurrences_table	70
98	2026_03_08_032137_create_event_occurrence_stats	71
99	2026_03_09_180430_add_teams_count_to_event_game_settings_table	72
100	2026_03_09_184141_create_event_role_slots_table	73
101	2026_03_18_185710_add_registration_mode_to_events_table	74
102	2026_03_18_185721_add_group_key_to_event_registrations_table	74
103	2026_03_18_195603_create_event_registration_group_invites_table	75
104	2026_03_18_200720_add_auto_join_after_registration_to_event_registration_group_invites_table	76
105	2026_03_19_044603_create_user_notifications_table	77
106	2026_03_20_164008_add_max_fields_to_users_table	78
107	2026_03_20_164035_create_max_bindings_table	78
108	2026_03_21_064914_create_notification_templates_table	79
109	2026_03_21_064946_create_broadcasts_table	79
110	2026_03_21_065021_create_broadcast_recipients_table	79
111	2026_03_21_155525_create_event_tournament_settings_table	80
112	2026_03_21_155555_create_event_teams_table	80
113	2026_03_21_155625_create_event_team_members_table	80
114	2026_03_21_155753_create_event_team_member_audits_table	80
115	2026_03_21_155829_create_event_team_applications_table	80
116	2026_03_22_075422_alter_event_team_members_add_team_role_and_position_code	81
117	2026_03_22_075458_backfill_event_team_members_team_role_and_position_code	81
118	2026_03_22_190400_alter_event_tournament_settings_add_scheme_and_team_limits	82
119	2026_03_23_035814_add_avatar_fields_to_users_table	83
120	2026_03_23_042618_drop_avatar_provider_url_from_users_table	84
123	2026_03_23_190504_migration_event_team_invites_00555_23032026	85
124	2026_03_23_202330_create_event_team_invites_table_v2	85
125	2026_03_24_141218_add_teams_count_to_events_table	86
126	2026_03_24_145623_add_teams_count_to_event_tournament_settings_table	87
127	2026_03_29_053200_create_user_notification_channels_table	88
128	2026_03_29_053349_create_channel_bind_requests_table	88
129	2026_03_29_053609_create_event_notification_channels_table	88
130	2026_03_29_053658_create_event_channel_messages_table	88
131	2026_03_29_090552_alter_notification_channel_tables_add_verified_at_and_cleanup_bind_requests	89
132	2026_03_29_093043_patch_notification_channel_tables	90
133	2026_03_30_191500_add_notification_targets_to_users_table	91
134	2026_03_30_192701_create_telegram_notify_bindings_table	92
135	2026_03_30_192702_create_vk_notify_bindings_table	92
136	2026_03_30_195648_alter_notify_bindings_add_state_columns	93
137	2026_04_02_161933_add_price_minor_and_currency_to_events_table	94
138	2026_04_03_101055_drop_timezone_from_users_table	95
139	2026_04_03_162858_add_child_age_range_to_events_table	96
140	2026_04_05_050903_2026_04_05_000001_add_is_bot_to_users	97
141	2026_04_05_050924_2026_04_05_000002_add_bot_assistant_to_events	97
142	2026_04_05_084102_add_event_photos_field_to_events_table	98
143	2026_04_07_071617_create_occurrence_waitlist_table	99
144	2026_04_08_091815_add_hide_age_to_users_table	100
145	2026_04_08_100544_add_missing_notification_templates	101
146	2026_04_08_111731_create_user_level_votes_table	102
147	2026_04_08_111759_create_user_play_likes_table	102
148	2026_04_08_154634_create_volleyball_schools_table	103
149	2026_04_08_202849_create_payment_settings_table	104
150	2026_04_08_202850_create_payments_table	104
151	2026_04_08_202850_create_virtual_wallets_table	104
152	2026_04_08_202850_create_wallet_transactions_table	104
153	2026_04_08_202851_add_payment_fields_to_event_registrations_table	104
154	2026_04_08_202851_add_payment_fields_to_events_table	104
155	2026_04_09_073332_create_page_views_table	105
156	2026_04_10_092306_create_subscription_templates_table	106
157	2026_04_10_092307_create_coupon_templates_table	106
158	2026_04_10_092307_create_coupons_table	106
159	2026_04_10_092307_create_subscription_coupon_logs_table	106
160	2026_04_10_092307_create_subscription_usages_table	107
161	2026_04_10_092307_create_subscriptions_table	107
162	2026_04_10_093201_add_foreign_keys_to_subscription_usages_table	108
163	2026_04_10_100126_add_subscription_coupon_to_event_registrations	109
164	2026_04_10_100948_add_confirmed_at_to_event_registrations	110
165	2026_04_11_025507_add_auto_booked_to_event_registrations	111
166	2026_04_11_172025_create_premium_subscriptions_table	112
167	2026_04_11_182714_create_friendships_table	113
168	2026_04_11_182714_create_profile_visits_table	113
169	2026_04_11_191820_add_notification_settings_to_premium_subscriptions	114
170	2026_04_12_035508_create_platform_payment_settings_table	115
171	2026_04_12_043526_add_pending_status_to_premium_subscriptions_status	116
172	2026_04_12_043743_make_organizer_id_nullable_in_payments	117
173	2026_04_12_074247_add_social_links_to_volleyball_schools	118
174	2026_04_12_131844_create_staff_assignments_table	119
175	2026_04_12_131844_create_staff_logs_table	119
176	2026_04_12_154502_add_duration_to_subscription_templates	120
177	2026_04_05_000001_add_is_bot_to_users	99
178	2026_04_05_000002_add_bot_assistant_to_events	99
179	2026_04_13_000001_add_yookassa_to_events	121
180	2026_04_13_184028_add_ad_event_price_to_payment_settings	122
181	2026_04_13_184950_add_ad_event_price_to_platform_payment_settings	123
182	2026_04_13_190308_add_ad_payment_status_to_events	124
183	2026_04_14_000010_add_ad_organizer_notified_to_events	125
184	2026_04_14_000011_add_payment_admin_id_to_platform_payment_settings	126
185	2026_04_14_000020_add_personal_bot_to_user_notification_channels	127
186	2026_04_14_000020_create_event_private_accesses_table	128
187	2026_04_14_000021_create_organizer_widgets_table	129
188	2026_04_14_000022_create_organizer_subscriptions_table	130
189	2026_04_14_000023_add_organizer_pro_prices_to_platform_payment_settings	131
190	2026_04_15_000001_add_is_test_to_users	132
191	2026_04_15_000002_add_merged_into_to_users	133
192	2026_04_16_125758_add_gender_limited_reg_starts_days_before_to_event_game_settings	134
193	2026_04_18_000001_create_tournament_stages_table	135
194	2026_04_18_000002_create_tournament_groups_table	136
195	2026_04_18_000003_create_tournament_group_teams_table	137
196	2026_04_18_000004_create_tournament_matches_table	138
197	2026_04_18_000005_create_tournament_standings_table	139
198	2026_04_18_000006_create_player_tournament_stats_table	140
199	2026_04_18_000007_create_player_career_stats_table	141
200	2026_04_18_100001_add_tournament_mvp_to_events	142
201	2026_04_18_200001_create_tournament_seasons_table	143
202	2026_04_18_200002_create_tournament_leagues_table	144
203	2026_04_18_200003_create_tournament_season_events_table	145
204	2026_04_18_200004_create_tournament_league_teams_table	146
205	2026_04_18_200005_create_tournament_season_stats_table	147
206	2026_04_19_100001_add_tournament_payment_fields	148
207	2026_04_20_000001_create_match_player_stats_table	149
208	2026_04_20_000002_add_detailed_stats_to_player_tournament_stats	150
209	2026_04_20_000003_add_detailed_stats_to_player_career_stats	151
210	2026_04_20_190000_add_season_id_to_events	152
211	2026_04_20_200000_add_occurrence_id_to_tournament_tables	153
212	2026_04_21_070000_add_courts_to_tournament_groups	154
213	2026_04_21_100000_fix_season_events_unique	155
214	2026_04_24_100001_create_leagues_table	156
215	2026_04_24_100002_add_league_id_to_tournament_seasons	157
216	2026_04_24_100756_create_event_occurrence_game_settings_table	158
217	2026_04_24_151308_create_event_occurrence_trainers_table	159
218	2026_04_24_200001_add_socials_to_leagues	160
219	2026_04_24_300001_add_full_settings_to_event_occurrences	161
220	2026_04_26_100001_add_notify_player_registrations_to_users	162
221	2026_04_26_200001_add_missing_notification_templates	163
222	2026_04_26_300001_add_organizer_registration_notification_templates	164
223	2026_04_26_400001_add_reserve_players_max_to_event_game_settings	165
224	2026_04_27_100000_add_bot_assistant_enabled_to_event_occurrences	166
225	2026_04_27_100001_add_profile_completed_at_to_users	167
226	2026_04_27_120000_add_organizer_note_to_event_registrations	168
227	2026_04_27_200001_backfill_profile_completed_at_full_profiles	169
228	2026_04_28_100000_create_device_tokens_table	170
229	2026_04_28_100001_add_biometric_token_to_users	171
230	2026_04_28_110000_create_event_registration_logs_table	172
231	2026_04_29_100001_add_organizer_action_notification_templates	173
232	2026_04_30_100001_add_is_hidden_to_users	174
233	2026_04_30_104449_add_apple_id_to_users_table	175
234	2026_05_01_100001_create_app_settings_table	176
235	2026_05_02_000001_create_tournament_tiebreakers_table	177
236	2026_05_02_000002_add_is_tiebreaker_to_tournament_matches_table	178
237	2026_05_02_140247_create_channel_publish_logs_table	179
238	2026_05_04_123117_create_notifications_table	180
239	2026_05_05_100000_add_google_id_to_users_table	181
240	2026_05_06_000001_create_tournament_tiebreaker_sets_table	182
241	2026_05_08_100000_add_locale_to_users_table	183
242	2026_05_09_120000_fix_team_invite_template_url	184
243	2026_05_09_140000_add_tournament_application_templates	185
244	2026_05_09_150000_add_allow_incomplete_application_to_tournament_settings	186
245	2026_05_11_100000_add_cancel_self_until_waitlist_to_events_and_occurrences	187
246	2026_05_13_100000_create_user_teams_tables	188
247	2026_05_14_180000_create_player_follows_and_hide_from_followers	189
248	2026_05_18_120000_add_sort_order_to_occurrence_waitlist	190
249	2026_05_19_161632_add_waitlist_auto_booked_and_organizer_auto_booked_notification_templates	191
250	2026_05_20_030817_fix_event_teams_unique_by_occurrence	192
251	2026_05_20_182339_add_notified_upcoming_at_to_tournament_matches	193
252	2026_05_21_100001_add_meta_to_tournament_matches	194
253	2026_05_21_100002_create_king_beach_standings_table	195
254	2026_05_27_000001_add_reserve_to_event_teams	196
255	2026_05_27_100001_add_message_thread_id_to_event_notification_channels	197
256	2026_05_27_200001_create_team_substitutions_table	198
257	2026_05_28_100001_add_followed_and_waitlisted_notification_templates	199
258	2026_06_07_100001_add_is_individually_edited_to_event_occurrences	200
259	2026_06_10_100001_add_openskill_ratings	201
260	2026_06_10_200001_add_openskill_history_and_pair_stats	202
261	2026_06_10_300001_add_direction_to_player_pair_stats	203
262	2026_06_14_100001_add_feeder_league_id_to_leagues	204
263	2026_06_14_200001_create_promotion_history_table	205
264	2026_06_14_300001_add_promotion_notification_templates	206
265	2026_06_17_100001_add_synced_at_to_tournament_season_events	207
266	2026_06_21_103202_create_athlete_profiles_table	208
267	2026_06_21_103204_create_athlete_devices_table	209
268	2026_06_21_103205_create_activity_sessions_table	210
269	2026_06_21_103206_create_activity_hr_samples_table	211
270	2026_06_21_151936_add_calories_kcal_to_activity_sessions	212
271	2026_06_21_151936_create_user_consents_table	213
272	2026_06_21_200001_add_reach_to_athlete_profiles	214
273	2026_06_21_200002_add_jump_fields_to_activity_sessions	215
274	2026_06_21_200003_create_activity_jump_events_table	216
275	2026_06_21_210001_create_activity_record_prompts_table	217
276	2026_06_22_100001_add_jump_height_coeff_to_athlete_profiles	218
277	2026_06_23_100000_fix_activity_sessions_device_id_fk	219
278	2026_06_24_300001_add_organizer_broadcast_notification_template	220
279	2026_06_25_100001_add_calorie_source_to_activity_sessions	221
280	2026_06_25_200001_add_push_provider_to_device_tokens	222
281	2026_06_29_173818_add_steps_to_activity_sessions	223
282	2026_06_29_180126_add_auto_start_to_athlete_devices	224
283	2026_06_29_181031_make_steps_nullable_in_activity_sessions	225
284	2026_06_30_082305_add_jump_mismatch_tracking_to_activity_sessions	226
285	2026_06_30_161604_add_preferred_device_to_athlete_profiles	227
286	2026_07_01_051230_add_source_to_activity_sessions	228
287	2026_07_04_000001_create_match_rally_events_table	229
288	2026_07_04_000002_add_club_manager_to_users	230
289	2026_07_04_000003_add_owner_to_locations	231
290	2026_07_04_000004_create_location_directions_table	232
291	2026_07_04_000005_create_location_courts_table	233
292	2026_07_04_000006_create_location_working_hours_table	234
293	2026_07_04_000007_add_timeline_color_to_events	235
294	2026_07_04_000008_create_court_bookings_table	236
295	2026_07_04_000009_create_court_price_rules_table	237
296	2026_07_04_000010_create_club_organizer_trust_table	238
297	2026_07_04_000011_add_court_booking_to_events	239
298	2026_07_04_000012_add_stats_processed_at_to_tournament_matches	240
299	2026_07_04_000013_add_guest_fields_to_court_bookings	241
300	2026_07_05_000001_add_is_indoor_to_location_courts	242
301	2026_07_05_000002_add_title_color_to_court_bookings	243
302	2026_07_05_000003_add_recurrence_to_court_bookings	244
303	2026_07_05_100001_add_payment_for_rentals_to_payment_settings	245
304	2026_07_06_000001_add_cancel_hours_to_locations	246
305	2026_07_06_000002_add_court_booking_id_to_payments	247
306	2026_07_06_000003_add_refund_policy_to_locations	248
307	2026_07_06_000004_add_reminder_flags_to_court_bookings	249
308	2026_07_07_000001_rename_t_offset_sec_to_ms_in_activity_jump_events	250
309	2026_07_07_000002_convert_existing_jump_offsets_to_ms	251
310	2026_07_08_100001_add_client_uuid_to_activity_sessions	252
311	2026_07_09_120000_add_retry_fields_to_notification_deliveries	253
312	2026_07_09_120100_add_notifications_enabled_flags_to_users	254
313	2026_07_10_120000_add_finalized_at_to_activity_sessions	255
314	2026_07_13_150000_add_waitlist_left_notification_templates	256
315	2026_07_13_160000_make_registration_id_nullable_add_meta_to_registration_logs	257
316	2026_07_17_120000_add_announcement_finalized_at_to_event_channel_messages	258
317	2026_07_17_130000_add_notify_new_events_in_city_to_users	259
318	2026_07_17_130100_add_city_notified_at_to_events	260
319	2026_08_03_064226_add_elo_processed_at_to_tournament_matches	261
320	2026_08_03_064227_add_tournament_completed_notified_at_to_events	262
321	2026_08_03_064228_backfill_elo_processed_at_for_completed_tournaments	263
322	2026_08_04_150000_add_division_tier_to_tournament_stages	264
323	2026_08_04_150001_backfill_division_tier_for_existing_stages	265
324	2026_08_24_180000_create_premium_auto_bookings_table	266
325	2026_08_24_180001_add_premium_auto_booking_fields_to_event_registrations_table	267
326	2026_08_26_090000_create_event_likes_table	268
327	2026_08_28_100000_add_telegram_user_id_to_users_table	269
328	2026_09_01_150000_add_occurrence_id_to_event_likes_table	270
329	2026_09_05_070736_add_cash_ban_fields_to_payments_table	271
330	2026_09_05_070736_add_cash_payment_tracking_enabled_to_events_table	272
331	2026_09_05_070736_add_organizer_scope_to_user_restrictions_table	273
332	2026_09_05_140626_add_cash_payment_review_tracking_to_event_occurrences_table	274
333	2026_09_05_141435_create_payment_late_marks_table	275
334	2026_09_05_143557_add_cash_payment_reminder_sent_at_to_event_occurrences_table	276
335	2026_09_07_175021_create_king_of_court_events_table	277
336	2026_09_09_000001_add_znamya_oktyabrya_settlement_to_cities	278
337	2026_09_09_080405_add_cash_payment_notification_templates	279
338	2026_09_11_150001_create_trainer_profiles_table	280
339	2026_09_11_150002_create_trainer_ratings_table	281
340	2026_09_11_160001_create_school_trainers_table	282
341	2026_09_11_160002_create_school_trainer_rates_table	283
342	2026_09_11_160003_add_trainer_assigned_notification_template	284
343	2026_09_11_163802_create_event_trainer_rates_table	285
344	2026_09_11_164611_add_trainer_rating_notified_at_to_event_occurrences	286
345	2026_09_11_164612_add_trainer_rating_request_notification_template	287
346	2026_09_25_161750_partial_unique_indexes_on_user_provider_ids	288
347	2026_09_25_180000_add_source_and_merged_from_to_account_links_table	289
348	2026_09_28_073218_add_cover_media_ids_to_volleyball_schools	290
349	2026_09_28_090000_add_subscription_low_visits_notification_template	291
350	2026_09_28_120000_create_brands_table	292
351	2026_09_28_120001_add_brand_id_to_users_table	293
352	2026_09_28_120002_add_brand_id_to_events_table	294
353	2026_09_29_120000_add_theme_and_icon_to_brands_table	295
354	2026_09_29_140000_add_menu_to_brands_table	296
355	2026_09_29_160000_add_is_outdoor_to_events_table	297
356	2026_09_30_120000_add_expiry_notice_to_organizer_subscriptions	298
357	2026_09_30_130000_add_expiry_notice_to_premium_subscriptions	299
358	2026_09_30_140000_add_organizer_pro_payment_notification_templates	300
359	2026_09_30_150000_add_collect_stats_to_events_table	301
360	2026_10_02_100000_add_half_year_price_to_platform_payment_settings	302
361	2026_10_02_100000_add_missing_notification_templates	303
362	2026_10_02_110000_add_premium_prices_to_platform_payment_settings	304
363	2026_10_02_120000_add_created_by_user_id_to_locations	305
364	2026_10_04_120000_create_subscription_auto_bookings_table	306
365	2026_10_04_120001_add_subscription_auto_booking_hint_template	307
366	2026_10_04_150000_add_registration_without_positions_to_event_game_settings	308
367	2026_10_05_000001_add_marfino_odintsovo_to_cities	309
368	2026_10_05_120000_add_can_manage_subs_to_organizer_staff	310
369	2026_10_06_130000_create_level_test_results_table	311
370	2026_10_07_100000_add_placeholder_fields_to_users	312
371	2026_10_07_200000_create_level_schemes_table	313
372	2026_10_11_120000_add_half_plan_to_premium_subscriptions_plan_check	314
373	2026_10_12_100000_add_country_code_to_users_table	315
374	2026_10_13_100000_add_subscription_registration_starts_at	316
375	2026_10_13_100100_add_subscription_early_registration_template	317
376	2026_10_14_100000_add_yookassa_receipt_to_platform_payment_settings	318
377	2026_10_14_110000_add_fee_tax_settings	319
378	2026_10_14_120000_add_fee_methods_json	320
379	2026_10_14_130000_add_tax_system_to_payment_settings	321
380	2026_10_14_140000_add_receipt_to_payment_settings	322
381	2026_10_14_150000_add_offer_choice_payment_methods	323
382	2026_10_14_160000_add_waitlist_payment_notification_templates	324
383	2026_10_17_100000_create_event_drafts_table	325
384	2026_10_21_100000_add_lineup_tracking_flags_and_seq_counter	326
385	2026_10_21_100100_add_seq_to_match_rally_events	327
386	2026_10_21_100200_create_match_lineup_tables	328
387	2026_10_21_200000_add_client_request_id_to_match_events	329
388	2026_10_22_100000_create_broadcast_tables	330
389	2026_10_22_200000_add_short_name_to_broadcast_team_styles	331
390	2026_10_23_100000_create_broadcast_destinations_table	332
391	2026_10_23_120000_create_broadcast_channels_table	333
392	2026_10_24_100000_scorer_links_and_audit_fk	334
393	2026_10_24_100100_add_broadcast_scorer_invited_notification_template	335
394	2026_10_24_120000_add_court_assigned_by_to_tournament_matches	336
395	2026_10_24_120000_add_started_at_to_tournament_matches	337
396	2026_10_24_130000_create_match_serve_marks_table	338
397	2026_10_28_100000_add_attack_type_to_match_rally_events	339
398	2026_10_28_120000_add_registration_by_roles_to_event_game_settings	340
399	2026_10_28_200000_rename_attack_types_to_new_values	341
400	2026_10_28_210000_add_min_teams_to_event_tournament_settings	342
401	2026_10_28_220000_add_min_players_to_event_tournament_settings	343
402	2026_10_29_100000_create_event_jersey_numbers_table	344
403	2026_10_29_120000_create_match_serve_firsts_table	345
404	2026_11_04_120000_create_city_aliases_and_featured	346
405	2026_11_04_130000_add_podosinki_land_to_cities	347
406	2026_11_04_150000_add_egypt_city_aliases	348
407	2026_11_04_160000_city_additions_and_source	349
408	2026_11_04_170000_create_countries_table	350
409	2026_11_04_180000_add_china_city_aliases	351
410	2026_11_04_190000_add_resort_city_aliases	352
411	2026_11_04_200000_clear_telegram_general_topic_id	353
412	2026_11_04_210000_add_destinations_batch2	354
413	2026_11_05_100000_event_drafts_multiple_per_user	355
414	2026_11_05_110000_users_registration_notify_channel	356
415	2026_11_05_120000_notify_bindings_created_by_admin	357
416	2026_11_05_130000_event_notification_channels_repeat_interval	358
417	2026_11_05_140000_event_notification_channels_include_description	359
418	2026_11_05_150000_create_page_view_totals_table	360
419	2026_11_05_160000_users_registration_notify_thread	361
420	2026_11_05_170000_max_login	362
421	2026_11_05_180000_create_biometric_devices_table	363
422	2026_11_06_100000_upcoming_block_controls	364
423	2026_11_06_120000_create_auth_login_events_table	365
424	2026_11_06_200000_user_team_members_is_reserve	366
425	2026_11_06_210000_events_notify_unrated_players	367
426	2026_11_09_190000_users_events_filters	368
427	2026_11_11_120000_enable_organizer_registration_notifications	369
428	2026_11_12_180000_create_rental_widgets_table	370
429	2026_11_12_190000_club_analytics_source_and_report	371
430	2026_11_13_100000_rental_widgets_kind	372
431	2026_11_14_120000_create_rental_clients	373
432	2026_11_14_130000_add_guest_locale_to_court_bookings	374
433	2026_11_20_180000_backfill_team_role_for_distributed_members	375
434	2026_11_21_100000_add_quorum_teams_count_to_event_occurrences	376
435	2026_11_21_110000_add_auto_quorum_settings	377
436	2026_12_11_120000_create_level_scales_and_shift_levels	378
437	2026_12_11_130000_add_level_confirmation_to_users	379
438	2026_12_11_150000_add_player_ratings	380
439	2026_12_12_100000_add_event_rating_ranges	381
440	2026_12_13_100000_add_rating_anchors_and_recalc	382
441	2026_12_13_110000_add_rating_games_to_users	383
442	2026_12_14_100000_add_organizer_rules_accepted_at_to_users	384
443	2026_12_15_100000_add_can_adjust_rating_to_users	385
444	2026_12_16_100000_add_rating_confirmed_value_to_users	386
445	2026_12_17_100000_create_level_scale_regions	387
446	2026_12_18_100000_create_player_rating_recalcs	388
447	2026_12_18_110000_add_batch_and_snapshots_to_rating_recalcs	389
448	2026_12_18_120000_create_player_rating_table_snapshots	390
449	2026_12_13_120000_add_notify_prompt_columns	391
\.


--
-- Name: migrations_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.migrations_id_seq', 449, true);


--
-- PostgreSQL database dump complete
--


