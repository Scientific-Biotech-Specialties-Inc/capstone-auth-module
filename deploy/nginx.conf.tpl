# Template rendered by the nginx image entrypoint (envsubst) using the env vars
# injected by the azure Container App. Placeholders are substituted at container
# start; the upstream hostnames are resolved at nginx config load.
#
# Env vars provided by apps.bicep (each already includes its http:// or https:// scheme):
#   ${AUTH_WEB_URL}          http://auth-web.<env>.<region>.azurecontainerapps.io
#   ${AUTH_API_URL}          http://auth-api.<env>.<region>.azurecontainerapps.io
#   ${SERMS_WEB_URL}         http://serms-web.<env>.<region>.azurecontainerapps.io
#   ${SERMS_API_URL}         http://serms-api.<env>.<region>.azurecontainerapps.io
#   ${PRS_WEB_URL}           https://prs-web... or in-cluster http://...
#   ${PRS_API_URL}           https://prs-api... or in-cluster http://...
#   ${CMS_WEB_URL}           https://cms-web... or in-cluster http://... (Unified Gateway)
#   ${TICKETING_WEB_URL}     Ticketing UI
#   ${TICKETING_GATEWAY_URL} Ticketing Gateway / Storage

map "$request_method:$uri:$http_accept" $auth_portal_navigation {
    default 0;
    ~*^[^:]+:/(api|oauth|prs|cms|serms|ticketing|storage)(/|:) 0;
    ~*^(GET|HEAD):[^:]*:.*text/html 1;
}

server {
    listen 5173;
    server_name _;
    server_tokens off;

    proxy_hide_header X-Powered-By;
    proxy_hide_header X-Frame-Options;
    proxy_hide_header X-Content-Type-Options;
    proxy_hide_header Referrer-Policy;

    add_header X-Frame-Options "SAMEORIGIN" always;
    add_header X-Content-Type-Options "nosniff" always;
    add_header Referrer-Policy "strict-origin-when-cross-origin" always;
    add_header Content-Security-Policy "default-src 'self'; script-src 'self' 'sha256-3GfSRSNU3AJRfw98L3rl/s1vsqFD1RapPJiVbo06WiU='; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; img-src 'self' data: blob: https://*.supabase.co; font-src 'self' data: https://fonts.gstatic.com; connect-src 'self' blob: https://*.supabase.co; frame-src 'self' blob: https://*.supabase.co; object-src 'self' blob:; worker-src 'self' blob:; frame-ancestors 'self'; base-uri 'self'; form-action 'self';" always;

    client_max_body_size 50M;
    proxy_ssl_server_name on;
    proxy_ssl_protocols TLSv1.2 TLSv1.3;

    # Graceful offline response for un-deployed / hibernated subgroups
    error_page 502 503 504 = @subgroup_offline;
    location @subgroup_offline {
        default_type application/json;
        return 503 '{"status":"unavailable","message":"This subgroup service is currently not deployed, scaling up from idle, or offline. Please retry in a few moments."}\n';
    }

    # ------------------------------------------------------------------------
    # Auth module web UI at the root (login page, callback handler)
    # ------------------------------------------------------------------------
    location / {
        # Select the document proxy before enabling interception of upstream errors.
        recursive_error_pages on;
        error_page 418 = @auth_portal_document;
        error_page 502 503 504 = @subgroup_offline;
        if ($auth_portal_navigation) { return 418; }

        proxy_pass ${AUTH_WEB_URL};
        proxy_http_version 1.1;
        proxy_set_header Upgrade $http_upgrade;
        proxy_set_header Connection "upgrade";
        proxy_set_header Host $proxy_host;
        proxy_set_header X-Forwarded-Host $host;
        proxy_set_header X-Real-IP $remote_addr;
        proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
        proxy_set_header X-Forwarded-Proto $scheme;
    }

    location @auth_portal_document {
        proxy_intercept_errors on;
        error_page 500 502 503 504 /__auth_portal_unavailable.html;
        proxy_pass ${AUTH_WEB_URL};
        proxy_http_version 1.1;
        proxy_set_header Upgrade $http_upgrade;
        proxy_set_header Connection "upgrade";
        proxy_set_header Host $proxy_host;
        proxy_set_header X-Forwarded-Host $host;
        proxy_set_header X-Real-IP $remote_addr;
        proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
        proxy_set_header X-Forwarded-Proto $scheme;
    }

    location = /__auth_portal_unavailable.html {
        internal;
        root /usr/share/nginx/html;
        add_header Cache-Control "no-store" always;
        add_header Retry-After $upstream_http_retry_after always;
    }

    location = /__auth_portal_error_mascot.png {
        root /usr/share/nginx/html;
    }

    # ------------------------------------------------------------------------
    # Auth API gateway
    # ------------------------------------------------------------------------
    location /api/ {
        client_max_body_size 2m;
        if ($content_type ~* "multipart/form-data") {
            return 415;
        }

        set $auth_header $http_authorization;
        if ($cookie_access_token) {
            set $auth_header "Bearer $cookie_access_token";
        }
        proxy_set_header Authorization $auth_header;
        proxy_set_header Cookie $http_cookie;
        proxy_pass ${AUTH_API_URL};
        proxy_http_version 1.1;
        proxy_set_header Upgrade $http_upgrade;
        proxy_set_header Connection "upgrade";
        proxy_set_header Host $proxy_host;
        proxy_set_header X-Forwarded-Host $host;
        proxy_set_header Content-Type $content_type;
        proxy_set_header X-Real-IP $remote_addr;
        proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
        proxy_pass_request_body on;
    }

    # ------------------------------------------------------------------------
    # SERMS API gateway  (/api/serms/* -> /api/*)
    # ------------------------------------------------------------------------
    location /api/serms/ {
        set $auth_header $http_authorization;
        if ($cookie_access_token) {
            set $auth_header "Bearer $cookie_access_token";
        }
        proxy_set_header Authorization $auth_header;
        proxy_set_header Cookie $http_cookie;
        proxy_pass ${SERMS_API_URL}/api/;
        proxy_http_version 1.1;
        proxy_set_header Upgrade $http_upgrade;
        proxy_set_header Connection "upgrade";
        proxy_set_header Host $proxy_host;
        proxy_set_header X-Forwarded-Host $host;
        proxy_set_header Content-Type $content_type;
        proxy_set_header X-Real-IP $remote_addr;
        proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
        proxy_pass_request_body on;
    }

    # Bare /serms (no trailing slash) -> /serms/
    location = /serms { return 302 https://$host/serms/; }

    # SERMS frontend at /serms/
    location /serms/ {
        proxy_pass ${SERMS_WEB_URL}/;
        proxy_http_version 1.1;
        proxy_set_header Upgrade $http_upgrade;
        proxy_set_header Connection "upgrade";
        proxy_set_header Host $proxy_host;
        proxy_set_header X-Forwarded-Host $host;
        proxy_set_header X-Real-IP $remote_addr;
        proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
        proxy_set_header X-Forwarded-Proto $scheme;
    }

    # ------------------------------------------------------------------------
    # PRS (Productivity Report System)
    # ------------------------------------------------------------------------
    location = /prs { return 302 https://$host/prs/; }

    location /prs/ {
        proxy_pass ${PRS_WEB_URL}/;
        proxy_http_version 1.1;
        proxy_set_header Upgrade $http_upgrade;
        proxy_set_header Connection "upgrade";
        proxy_set_header Host $proxy_host;
        proxy_set_header X-Forwarded-Host $host;
        proxy_set_header X-Real-IP $remote_addr;
        proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
        proxy_set_header X-Forwarded-Proto $scheme;
    }

    location /api/prs/ {
        set $auth_header $http_authorization;
        if ($cookie_access_token) {
            set $auth_header "Bearer $cookie_access_token";
        }
        proxy_set_header Authorization $auth_header;
        proxy_set_header Cookie $http_cookie;
        proxy_pass ${PRS_API_URL}/api/;
        proxy_http_version 1.1;
        proxy_set_header Upgrade $http_upgrade;
        proxy_set_header Connection "upgrade";
        proxy_set_header Host $proxy_host;
        proxy_set_header X-Forwarded-Host $host;
        proxy_set_header Content-Type $content_type;
        proxy_set_header X-Real-IP $remote_addr;
        proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
        proxy_pass_request_body on;
        proxy_read_timeout 180s;
    }

    # ------------------------------------------------------------------------
    # CMS (Contract Management System)
    # ------------------------------------------------------------------------
    location = /cms { return 302 https://$host/cms/; }

    # CMS frontend at /cms/ (Unified Gateway on CMS subscription)
    location /cms/ {
        proxy_pass ${CMS_WEB_URL}/cms/;
        proxy_http_version 1.1;
        proxy_set_header Upgrade $http_upgrade;
        proxy_set_header Connection "upgrade";
        proxy_set_header Host $proxy_host;
        proxy_set_header X-Forwarded-Host $host;
        proxy_set_header X-Real-IP $remote_addr;
        proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
        proxy_set_header X-Forwarded-Proto $scheme;
        proxy_read_timeout 180s;
    }

    # CMS API gateways (/api/vendor, /api/contract, /api/search, /api/notification, /api/ai, /api/analytics)
    location ~ ^/api/(vendor|contract|search|notification|ai|analytics) {
        client_max_body_size 25m;
        set $auth_header $http_authorization;
        if ($cookie_access_token) {
            set $auth_header "Bearer $cookie_access_token";
        }
        proxy_set_header Authorization $auth_header;
        proxy_set_header Cookie $http_cookie;
        proxy_pass ${CMS_WEB_URL};
        proxy_http_version 1.1;
        proxy_set_header Upgrade $http_upgrade;
        proxy_set_header Connection "upgrade";
        proxy_set_header Host $proxy_host;
        proxy_set_header X-Forwarded-Host $host;
        proxy_set_header Content-Type $content_type;
        proxy_set_header X-Real-IP $remote_addr;
        proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
        proxy_pass_request_body on;
        proxy_read_timeout 180s;
    }

    # ------------------------------------------------------------------------
    # TS (Ticketing System)
    # ------------------------------------------------------------------------
    location = /ticketing { return 302 https://$host/ticketing/; }

    location /ticketing/ {
        proxy_pass ${TICKETING_WEB_URL}/;
        proxy_http_version 1.1;
        proxy_set_header Upgrade $http_upgrade;
        proxy_set_header Connection "upgrade";
        proxy_set_header Host $proxy_host;
        proxy_set_header X-Forwarded-Host $host;
        proxy_set_header X-Real-IP $remote_addr;
        proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
        proxy_set_header X-Forwarded-Proto $scheme;
    }

    location /api/ticketing/ {
        set $auth_header $http_authorization;
        if ($cookie_access_token) { set $auth_header "Bearer $cookie_access_token"; }
        proxy_set_header Authorization $auth_header;
        proxy_set_header Cookie $http_cookie;
        proxy_pass ${TICKETING_GATEWAY_URL}/api/ticketing/;
        proxy_http_version 1.1;
        proxy_set_header Host $proxy_host;
        proxy_read_timeout 180s;
    }

    location /storage/ {
        proxy_pass ${TICKETING_GATEWAY_URL}/storage/;
        proxy_http_version 1.1;
        proxy_set_header Host $proxy_host;
    }
}
