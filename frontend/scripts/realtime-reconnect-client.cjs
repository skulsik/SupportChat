const WebSocket = require('ws');
const crypto = require('crypto');

const API = 'http://nginx';
const ORIGIN = 'http://localhost:3000';
const CHANNEL = 'private-support.tickets';

const EMAIL = process.env.TEST_EMAIL || 'support1@supportchat.local';
const PASSWORD = process.env.TEST_PASSWORD || 'Support123!';

let cookies = {};
let xsrf = '';
let socketId = null;
let ws = null;
let reconnecting = false;
let finished = false;

function log(step, message, data = '') {
    console.log(`[${new Date().toISOString()}] [${step}] ${message}`, data);
}

function fail(step, message, data = '') {
    log('FAIL:' + step, message, data);
    process.exitCode = 1;
    finished = true;
    if (ws) ws.close();
    process.exit(1);
}

function fingerprint(value) {
    if (!value) return 'MISSING';
    return crypto.createHash('sha256').update(value).digest('hex').slice(0, 12);
}

function cookieState() {
    return {
        session: fingerprint(cookies['supportchat_session']),
        xsrf: fingerprint(cookies['XSRF-TOKEN']),
        names: Object.keys(cookies),
    };
}

function cookieHeader() {
    return Object.entries(cookies)
        .map(([k, v]) => `${k}=${v}`)
        .join('; ');
}

function updateCookies(response) {
    const headers = response.headers.getSetCookie
        ? response.headers.getSetCookie()
        : [response.headers.get('set-cookie')].filter(Boolean);

    for (const header of headers) {
        const pair = header.split(';')[0];
        const index = pair.indexOf('=');
        if (index < 0) continue;

        const name = pair.slice(0, index);
        const value = pair.slice(index + 1);
        cookies[name] = value;

        if (name === 'XSRF-TOKEN') {
            xsrf = decodeURIComponent(value);
        }
    }
}

async function request(step, path, options = {}) {
    const headers = {
        Accept: 'application/json',
        Origin: ORIGIN,
        Referer: ORIGIN + '/',
        Cookie: cookieHeader(),
        ...options.headers,
    };

    if (xsrf && options.method && options.method !== 'GET') {
        headers['X-XSRF-TOKEN'] = xsrf;
    }

    log(step + ':REQUEST_META', JSON.stringify({
        url: API + path,
        origin: headers.Origin,
        referer: headers.Referer,
        cookie_names: Object.keys(cookies),
        session_fingerprint: fingerprint(cookies['supportchat_session']),
        xsrf_header_present: Boolean(headers['X-XSRF-TOKEN']),
    }));

    log(step + ':COOKIE_BEFORE', JSON.stringify(cookieState()));

    const response = await fetch(API + path, {
        ...options,
        headers,
        redirect: 'manual',
    });

    const setCookieNames = response.headers.getSetCookie
        ? response.headers.getSetCookie().map(v => v.split('=')[0])
        : [];

    updateCookies(response);

    log(step + ':COOKIE_AFTER', JSON.stringify({
        cookies: cookieState(),
        responseSetCookieNames: setCookieNames,
    }));

    const body = await response.text();

    let parsed;
    try {
        parsed = body ? JSON.parse(body) : null;
    } catch {
        parsed = body;
    }

    log(step + ':RESPONSE_META', JSON.stringify({
        status: response.status,
        content_type: response.headers.get('content-type'),
        www_authenticate: response.headers.get('www-authenticate'),
        location: response.headers.get('location'),
        set_cookie_names: setCookieNames,
    }));

    log(step, `HTTP ${response.status}`, body.slice(0, 500));

    if (!response.ok) {
        fail(step, `HTTP ${response.status}`, body.slice(0, 1500));
    }

    return parsed;
}

async function debugSession(label) {
    const result = await request(label + ':session', '/api/_debug/session');
    log(label + ':SESSION_STATE', 'Состояние серверной сессии', JSON.stringify(result));
    return result;
}

async function apiChecks(label) {
    log(label, 'Проверяем пользовательскую сессию');

    await debugSession(label + ':before_user');

    const user = await request(label + ':user', '/api/user');
    if (!user?.data?.user) fail(label, 'В ответе /api/user нет пользователя');

    log(label, `Авторизован: ${user.data.user.email}, role=${user.data.user.role}`);

    await request(label + ':tickets', '/api/tickets');

    log(label, 'API-проверки пройдены');
}

async function authorizeChannel(currentSocketId) {
    const body = new URLSearchParams({
        socket_id: currentSocketId,
        channel_name: CHANNEL,
    });

    const result = await request('CHANNEL_AUTH', '/broadcasting/auth', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/x-www-form-urlencoded',
        },
        body,
    });

    if (!result?.auth) {
        fail('CHANNEL_AUTH', 'Сервер не вернул auth для приватного канала');
    }

    await debugSession('CHANNEL_AUTH:after');

    return result;
}

function connectWebSocket(isReconnect) {
    return new Promise((resolve, reject) => {
        let subscribed = false;
        let established = false;

        const url =
            `ws://reverb:8080/app/${global.reverbKey}` +
            '?protocol=7&client=js&version=8.4.0&flash=false';

        log(isReconnect ? 'RECONNECT' : 'WEBSOCKET', 'Подключаемся к Reverb');

        ws = new WebSocket(url);

        const timeout = setTimeout(() => {
            if (!subscribed) {
                const error = new Error('Таймаут ожидания подписки на приватный канал');

                if (isReconnect) {
                    reject(error);
                } else {
                    fail('WEBSOCKET_TIMEOUT', error.message);
                }
            }
        }, 20000);

        ws.on('open', () => log('WEBSOCKET', 'TCP/WebSocket соединение установлено'));

        ws.on('message', async raw => {
            let message;

            try {
                message = JSON.parse(raw.toString());
            } catch {
                return;
            }

            if (message.event === 'pusher:connection_established') {
                established = true;

                try {
                    const data = JSON.parse(message.data);
                    socketId = data.socket_id;

                    log('WEBSOCKET', `Connection established, socket_id=${socketId}`);

                    const auth = await authorizeChannel(socketId);

                    ws.send(JSON.stringify({
                        event: 'pusher:subscribe',
                        data: {
                            channel: CHANNEL,
                            auth: auth.auth,
                        },
                    }));
                } catch (error) {
                    fail('CHANNEL_AUTH', error.message);
                }
            }

            if (message.event === 'pusher_internal:subscription_succeeded') {
                subscribed = true;
                clearTimeout(timeout);

                log('CHANNEL', `Подписка подтверждена: ${CHANNEL}`);

                if (!isReconnect) {
                    log('READY_FOR_RESTART', 'Останавливайте и запускайте Reverb');
                    resolve();
                } else {
                    try {
                        await apiChecks('AFTER_RECONNECT');
                        log('SUCCESS', 'WebSocket восстановлен, приватный канал авторизован, API работает');
                        finished = true;
                        ws.close();
                        resolve();
                    } catch (error) {
                        fail('AFTER_RECONNECT', error.message);
                    }
                }
            }

            if (message.event === 'pusher:error') {
                fail('PUSHER_ERROR', 'Reverb вернул ошибку', message.data);
            }
        });

        ws.on('close', (code, reason) => {
            clearTimeout(timeout);
            log('WEBSOCKET_CLOSE', `code=${code}, reason=${reason.toString()}`);

            if (!isReconnect && !finished) {
                log('REVERB_STOP_DETECTED', 'Соединение закрыто');
                resolve();
            } else if (isReconnect && !subscribed && !finished) {
                reject(new Error(`Соединение закрыто до подписки: code=${code}`));
            }
        });

        ws.on('error', error => {
            log('WEBSOCKET_ERROR', error.message);

            if (!isReconnect && !established) {
                fail('WEBSOCKET', error.message);
            } else if (isReconnect && !finished) {
                reject(error);
            }
        });
    });
}

async function main() {
    log('START', 'Начинаем сквозной тест');

    // 1. Получаем CSRF cookie.
    await request('CSRF', '/sanctum/csrf-cookie');

    if (!cookies['XSRF-TOKEN'] || !cookies['supportchat_session']) {
        fail('CSRF', 'Не получены XSRF-TOKEN или supportchat_session');
    }

    log('CSRF', 'CSRF и session cookies получены');

    // 2. Авторизация.
    await request('LOGIN', '/api/login', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
            email: EMAIL,
            password: PASSWORD,
        }),
    });

    log('LOGIN', 'Авторизация выполнена');

    // 3. Проверка API до отключения.
    await apiChecks('BEFORE_RESTART');

    // 4. Получаем публичную конфигурацию Reverb.
    const config = await request('REALTIME_CONFIG', '/api/realtime/config');
    if (!config?.key) fail('REALTIME_CONFIG', 'Не получен публичный Reverb key');

    global.reverbKey = config.key;

    // 5. Первичное WebSocket-соединение и приватный канал.
    await connectWebSocket(false);

    // 6. Ждём, пока Bash остановит и снова запустит Reverb.
    await new Promise(resolve => {
        const interval = setInterval(() => {
            if (ws?.readyState === WebSocket.CLOSED) {
                clearInterval(interval);
                resolve();
            }
        }, 300);
    });

    // 7. Проверяем, что HTTP-сессия пережила остановку Reverb.
    await apiChecks('DURING_REVERB_OUTAGE');

    // 8. Ждём запуска Reverb и повторяем подключение.
    let connected = false;

    for (let attempt = 1; attempt <= 20; attempt++) {
        if (finished) return;

        log('RECONNECT', `Попытка ${attempt}/20`);

        try {
            await connectWebSocket(true);
            connected = true;
            break;
        } catch (error) {
            log('RECONNECT_WAIT', error.message);
        }

        await new Promise(resolve => setTimeout(resolve, 2000));
    }

    if (!connected && !finished) {
        fail('RECONNECT', 'Не удалось восстановить WebSocket');
    }
}

main().catch(error => fail('UNHANDLED', error.stack || error.message));
