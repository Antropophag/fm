# Disposable candidate: same data contract, different static content.
ARG BASE
FROM ${BASE}
USER root
RUN set -eu; cd /workspace/fmonitor-2; \
    test -s public/help/guide.css; printf '\nbody { color: #333; }\n' >>public/help/guide.css; \
    sed -i 's|<h1>Восстановление пароля</h1>|<h1>Восстановить пароль</h1>|' app/YiiRuntime/Views/forgot-password.php; \
    sha256sum /usr/local/share/fmonitor2/runtime-build-id public/help/guide.css app/YiiRuntime/Views/forgot-password.php | sha256sum | cut -d' ' -f1 >/tmp/id; \
    install -m 0444 /tmp/id /usr/local/share/fmonitor2/runtime-build-id; rm /tmp/id
ARG FIXTURE_REVISION
LABEL org.opencontainers.image.revision=$FIXTURE_REVISION
USER 10001:10001
