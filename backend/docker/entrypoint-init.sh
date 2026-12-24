#!/bin/sh

set -eu

APP_DIR="/var/www/html"
ENV_FILE="${APP_DIR}/.env"
ENV_EXAMPLE="${APP_DIR}/.env.example"

echo "[init] Starting SupportChat initialization..."

if [ ! -f "$ENV_FILE" ]; then
    echo "[init] Creating .env from .env.example"

    if [ ! -f "$ENV_EXAMPLE" ]; then
        echo "[init] ERROR: .env.example not found"
        exit 1
    fi

    cp "$ENV_EXAMPLE" "$ENV_FILE"
fi

set_env_value() {
    key="$1"
    value="$2"

    if grep -q "^${key}=" "$ENV_FILE"; then
        sed -i "s|^${key}=.*|${key}=${value}|" "$ENV_FILE"
    else
        printf '\n%s=%s\n' "$key" "$value" >> "$ENV_FILE"
    fi
}

get_env_value() {
    key="$1"
    value="$(grep -m 1 "^${key}=" "$ENV_FILE" | cut -d '=' -f 2- || true)"
    printf '%s' "$value"
}

generate_secret() {
    php -r 'echo bin2hex(random_bytes(32));'
}

APP_KEY="$(get_env_value APP_KEY)"

if [ -z "$APP_KEY" ]; then
    echo "[init] Generating Laravel APP_KEY"
    APP_KEY="base64:$(php -r 'echo base64_encode(random_bytes(32));')"
    set_env_value APP_KEY "$APP_KEY"
fi

for KEY in REVERB_APP_ID REVERB_APP_KEY REVERB_APP_SECRET; do
    VALUE="$(get_env_value "$KEY")"

    if [ -z "$VALUE" ]; then
        echo "[init] Generating ${KEY}"
        VALUE="$(generate_secret)"
        set_env_value "$KEY" "$VALUE"
    fi
done

echo "[init] Application environment is ready."
echo "[init] Initialization completed successfully."
