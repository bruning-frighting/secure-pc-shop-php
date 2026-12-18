#!/usr/bin/env bash
# Tạo CA nội bộ và chứng chỉ TLS cho môi trường local/dev.
#  - deploy/nginx/certs/server.{crt,key}   : nginx (SAN localhost, 127.0.0.1)
#  - deploy/mssql/certs/ca.crt             : CA mount vào app (TrustServerCertificate=no, N8)
#  - deploy/mssql/certs/server.{crt,key}   : SQL Server (SAN db, localhost)
# ca.key không được mount vào container nào.
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
NGINX_DIR="$ROOT/deploy/nginx/certs"
MSSQL_DIR="$ROOT/deploy/mssql/certs"
WORK="$(mktemp -d)"
trap 'rm -rf "$WORK"' EXIT

mkdir -p "$NGINX_DIR" "$MSSQL_DIR"

# 1. CA nội bộ
openssl req -x509 -newkey rsa:3072 -nodes -days 825 \
  -keyout "$WORK/ca.key" -out "$MSSQL_DIR/ca.crt" \
  -subj "/CN=SecurePC Local CA" \
  -addext "basicConstraints=critical,CA:TRUE" \
  -addext "keyUsage=critical,keyCertSign,cRLSign"

# 2. Chứng chỉ SQL Server (tên máy chủ trong mạng docker là "db")
cat > "$WORK/mssql.ext" <<'EOF'
subjectAltName=DNS:db,DNS:localhost,IP:127.0.0.1
extendedKeyUsage=serverAuth
keyUsage=digitalSignature,keyEncipherment
EOF
openssl req -newkey rsa:2048 -nodes -keyout "$MSSQL_DIR/server.key" \
  -out "$WORK/mssql.csr" -subj "/CN=db"
openssl x509 -req -in "$WORK/mssql.csr" -CA "$MSSQL_DIR/ca.crt" -CAkey "$WORK/ca.key" \
  -CAcreateserial -out "$MSSQL_DIR/server.crt" -days 365 -extfile "$WORK/mssql.ext"
# Container mssql (uid 10001) phải đọc được khóa khi copy; tệp này nằm trong .gitignore.
chmod 644 "$MSSQL_DIR/server.key"

# 3. Chứng chỉ nginx (tự ký bằng CA nội bộ)
cat > "$WORK/nginx.ext" <<'EOF'
subjectAltName=DNS:localhost,IP:127.0.0.1
extendedKeyUsage=serverAuth
keyUsage=digitalSignature,keyEncipherment
EOF
openssl req -newkey rsa:2048 -nodes -keyout "$NGINX_DIR/server.key" \
  -out "$WORK/nginx.csr" -subj "/CN=localhost"
openssl x509 -req -in "$WORK/nginx.csr" -CA "$MSSQL_DIR/ca.crt" -CAkey "$WORK/ca.key" \
  -CAcreateserial -out "$NGINX_DIR/server.crt" -days 365 -extfile "$WORK/nginx.ext"
chmod 600 "$NGINX_DIR/server.key"

echo "Đã tạo chứng chỉ trong deploy/nginx/certs và deploy/mssql/certs."
echo "Để trình duyệt tin cậy nginx, thêm $MSSQL_DIR/ca.crt vào kho chứng chỉ gốc của hệ điều hành."
