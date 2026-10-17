# The API's security headers (Phase 14, D8 — App\Http\Middleware\SecurityHeaders)
# on every response, including those nginx or PHP-FPM answer without Laravel
# (denied dotfiles, unknown *.php). Shared by the development server
# (default.conf) and the production image (docker/nginx/Dockerfile.prod);
# keep it identical to SecurityHeaders::HEADERS — the production smoke test
# (deploy/ci/smoke-test.sh) compares the two. Included at server level: a
# location with its own add_header or fastcgi_hide_header would drop these.
#
# Not *.conf, so nginx does not load it on its own from conf.d.

add_header X-Content-Type-Options "nosniff" always;
add_header X-Frame-Options "DENY" always;
add_header Referrer-Policy "no-referrer" always;
add_header Cache-Control "no-store, private" always;
add_header Content-Security-Policy "default-src 'none'; frame-ancestors 'none'; base-uri 'none'; form-action 'none'" always;
add_header Permissions-Policy "camera=(), microphone=(), geolocation=(), payment=(), usb=()" always;
add_header Cross-Origin-Resource-Policy "same-origin" always;
add_header Cross-Origin-Opener-Policy "same-origin" always;

# The app sets these itself; nginx adds them for every response, so drop the
# upstream copies to avoid duplicate headers.
fastcgi_hide_header X-Content-Type-Options;
fastcgi_hide_header X-Frame-Options;
fastcgi_hide_header Referrer-Policy;
fastcgi_hide_header Cache-Control;
fastcgi_hide_header Content-Security-Policy;
fastcgi_hide_header Permissions-Policy;
fastcgi_hide_header Cross-Origin-Resource-Policy;
fastcgi_hide_header Cross-Origin-Opener-Policy;
fastcgi_hide_header X-Powered-By;
