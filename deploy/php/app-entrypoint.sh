#!/bin/sh
# Entrypoint của image SecurePC. Nếu CA nội bộ của SQL Server được mount (N8: TrustServerCertificate=no),
# ghép vào bó CA hệ thống và trỏ SSL_CERT_FILE tới đó trước khi chạy lệnh chính.
set -eu

CA_MOUNT=/run/secrets/mssql-ca.pem
if [ -r "$CA_MOUNT" ]; then
    BUNDLE=/tmp/ca-bundle.pem
    cat /etc/ssl/certs/ca-certificates.crt "$CA_MOUNT" > "$BUNDLE"
    export SSL_CERT_FILE="$BUNDLE"
fi

exec "$@"
