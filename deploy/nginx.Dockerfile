FROM nginx:1.27-alpine

# The official nginx image auto-renders /etc/nginx/templates/*.template with
# envsubst on startup. Our four *_URL env vars set by the Container App are
# substituted here; all native nginx variables ($host, $uri, ...) pass through.
COPY deploy/nginx.conf.tpl /etc/nginx/templates/default.conf.template
COPY nginx/__auth_portal_unavailable.html /usr/share/nginx/html/__auth_portal_unavailable.html
COPY web-interface/public/sbsi-mascot.png /usr/share/nginx/html/__auth_portal_error_mascot.png

EXPOSE 5173
