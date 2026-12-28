# Disposable candidate: optional bounded PHP and JS changes in addition to styling.
ARG BASE
FROM ${BASE}
USER root
ARG PAIR_FIXTURE=no
RUN set -eu; cd /workspace/fmonitor-2; \
    if [ "$PAIR_FIXTURE" = yes ]; then \
      sed -i '/if (\$selected\[.*excludeDismissed.*continue;/ { N; s/if (\(.*\)) continue;\n *if (\(.*\)) continue;/if ((\2) || (\1)) continue;/; }' app/Otiz/OtizCalculationReportFilter.php; \
      grep -Fq 'if (($selected[' app/Otiz/OtizCalculationReportFilter.php; \
      sed -i 's/setTimeout(load, 220)/setTimeout(load, 300)/' app/YiiRuntime/Assets/search-suggestions.js; \
      sed -i 's/Фонд, выплаты и готовность монтажных объектов/Фонд и выплаты по монтажным объектам/' app/YiiRuntime/Views/otiz.php; \
      sed -i 's/Скачать последний шаблон/Скачать актуальный шаблон/' app/YiiRuntime/Assets/template-offer.js; \
      grep -q 'Фонд и выплаты по монтажным объектам' app/YiiRuntime/Views/otiz.php; \
      grep -q 'Скачать актуальный шаблон' app/YiiRuntime/Assets/template-offer.js; \
      grep -q 'load, 300' app/YiiRuntime/Assets/search-suggestions.js; \
    fi; \
    test -s public/help/guide.css; printf '\nbody { color: #333; }\n' >>public/help/guide.css; \
    sed -i 's|<h1>Восстановление пароля</h1>|<h1>Восстановить пароль</h1>|' app/YiiRuntime/Views/forgot-password.php; \
    sha256sum /usr/local/share/fmonitor2/runtime-build-id public/help/guide.css app/YiiRuntime/Views/forgot-password.php | sha256sum | cut -d' ' -f1 >/tmp/id; \
    install -m 0444 /tmp/id /usr/local/share/fmonitor2/runtime-build-id; rm /tmp/id
ARG FIXTURE_REVISION
LABEL org.opencontainers.image.revision=$FIXTURE_REVISION
USER 10001:10001
