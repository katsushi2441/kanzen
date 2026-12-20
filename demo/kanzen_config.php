<?php
/** デモ（proto.exbridge.jp に置く予定）の設定。訪問者ごとに別の見本データを作り、2日で消す。AI の合言葉は配置のときに足す。 */
define('KZ_ORG_NAME', 'くらげ建設（デモ・架空）');
define('KZ_DEMO', true);
define('KZ_MAX_MB', 5);
// デモの AI は gemma4（当社サーバーの共通の中継 :18343 経由）。
define('KZ_AI_URL', 'http://exbridge.ddns.net:18343/v1/chat/completions');
define('KZ_AI_MODEL', 'gemma4:12b-it-qat');
