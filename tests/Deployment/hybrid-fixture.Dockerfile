# Disposable test adapter only. Use two different existing trusted FM images.
ARG BASE
FROM ${BASE}
USER root
COPY app/Runtime/RuntimeConfiguration.php app/Runtime/RuntimeStartupAttestation.php app/Runtime/
RUN set -eu; cd /workspace/fmonitor-2; \
    sha256sum /usr/local/share/fmonitor2/runtime-build-id app/Runtime/RuntimeConfiguration.php app/Runtime/RuntimeStartupAttestation.php | sha256sum | cut -d' ' -f1 >/tmp/id; \
    install -m 0444 /tmp/id /usr/local/share/fmonitor2/runtime-build-id; rm /tmp/id
ARG FIXTURE_REVISION
LABEL org.opencontainers.image.revision=$FIXTURE_REVISION
USER 10001:10001
