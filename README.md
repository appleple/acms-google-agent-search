# Google Agent Search

Google の Agent Search（旧 Vertex AI Search / Discovery Engine API）を使って、a-blog cms でサイト内検索をします。

Google Custom Search JSON API（Json_2Tpl で使っていたもの）は **2027-01-01 に終了**します。検索結果は旧 Custom Search JSON API と同じ変数名で出すので、既存の検索テンプレートはモジュール名の差し替えを中心に移行できます。

## 動作環境

- a-blog cms Ver. 3.2.27 以降
- PHP 8.1〜8.5
- `HOOK_ENABLE` の設定は不要です（Hook を使いません）

## できること

| 機能 | 説明 |
| --- | --- |
| 検索モジュール | 標準テンプレート用の `GoogleAgentSearch`、Twig テンプレート用の `V2_GoogleAgentSearch` |
| 旧変数との互換 | `items` / `htmlTitle` / `link` / `snippet` / `queries.nextPage` / `searchInformation.totalResults` / `spelling.correctedQuery` など |
| ページャー | `start`（1 始まり）を Google の `offset`（0 始まり）に変換。ページ番号の一覧 `pager.pages` も出す |
| 2 つの接続方式 | **lite**（API キー・searchLite）と **standard**（サービスアカウント・search） |
| 検索オプション | スペル訂正（自動 / 提案のみ / 無効）、SafeSearch、国コード |
| エラーの区別 | 「0 件」と「失敗」をテンプレートで区別できる（`searchStatus` と `error.code`） |
| キャッシュ | 結果を一定時間キャッシュ。上限超過のときは古いキャッシュを返す |

## セットアップ（lite モード・API キー）

公開ウェブサイトの検索ならこちらで足ります。

1. Google Cloud プロジェクトを用意し、AI Applications でアプリを作ります。
   - アプリタイプ: 検索
   - Enterprise edition features: オン（ウェブサイトの検索に必須。オフのままだと `failed_precondition` になります。あとからオンにした場合、反映まで数分かかり、その間は成功と失敗が交互に起きることがあります）
   - Generative Responses: オフ
   - 場所: global
2. データストアを「Website Content」で作り、Advanced website indexing を**オフ**にして自サイトの URL を登録します。
3. API キーを作ります。
   - アプリケーションの制限: **リファラー制限は付けない**（ブラウザのプライバシー設定でリファラーが送られないことがあるため）。代わりに **IP アドレス制限**（Web サーバーの IP）を付けます
   - API の制限: `discoveryengine.googleapis.com` だけに絞ります
4. a-blog cms の管理画面で Google Agent Search をインストールし、使うブログで有効にします。
5. 管理画面の「Google Agent Search」の設定ページで、プロジェクト ID・アプリ（エンジン）ID・API キーを入力して保存します。
6. 検索テンプレートのモジュール名を差し替えます（「テンプレートの移行」を参照）。

## セットアップ（standard モード・サービスアカウント）

公開ウェブサイト以外のデータストアや、Google が推奨する `search` メソッドを使う場合はこちらです。

1. lite の手順 1〜2 と同じくアプリとデータストアを作ります。
2. サービスアカウントを作り、Discovery Engine の閲覧者（`roles/discoveryengine.viewer`）以上のロールを付けて、JSON キーをダウンロードします。
3. JSON キーを置きます。認証に使うため、**公開ディレクトリの外**に置くことを推奨します（例: `/home/example/private/google-agent-search.json`）。公開ディレクトリ（a-blog cms の設置ディレクトリ）の中に置く場合は、`.htaccess` などでブラウザから読めないようにしてください（a-blog cms の `private/` には `Deny from all` を書いた `htaccess.txt` が同梱されており、`.htaccess` として置くと配信を止められます）。
4. 設定ページで「接続方式」を standard にし、サービスアカウントキーのパスを入力します。

アクセストークンは有効期限の 5 分前まで再利用します。

### 環境変数で渡す

API キーとサービスアカウントキーのパスは、管理画面に保存せず環境変数でも渡せます。環境変数があれば、設定ページの値より優先します。

| 環境変数 | 内容 |
| --- | --- |
| `GOOGLE_AGENT_SEARCH_API_KEY` | API キー（lite） |
| `GOOGLE_AGENT_SEARCH_SERVICE_ACCOUNT_PATH` | サービスアカウントキーのパス（standard） |

## 設定項目

接続先と認証情報は Google Agent Search の設定ページ（ブログごと）で、検索結果の表示の条件はモジュール ID の編集画面の「表示設定」で設定します。同じ項目を二か所には置きません。

### 設定ページ（ブログごと）

コンフィグセットの割り当てに関係なく、設定ページの値を使います。

| 項目 | キー | デフォルト値 | 説明 |
| --- | --- | --- | --- |
| 接続方式 | `google_agent_search_mode` | `lite` | `lite`（API キー）/ `standard`（サービスアカウント） |
| プロジェクト ID | `google_agent_search_project_id` | | 必須 |
| アプリ（エンジン）ID | `google_agent_search_engine_id` | | 必須 |
| ロケーション | `google_agent_search_location` | `global` | |
| サービング設定 | `google_agent_search_serving_config` | `default_search` | |
| API キー | `google_agent_search_api_key` | | lite で必須 |
| サービスアカウントキーのパス | `google_agent_search_service_account_path` | | standard で必須 |
| キャッシュ時間（秒） | `google_agent_search_cache_ttl` | `0` | 0〜86400。0 はキャッシュしない |
| タイムアウト（秒） | `google_agent_search_timeout` | `10` | 1〜60 |

### モジュール ID の「表示設定」

空欄の項目はデフォルト値になります。モジュール ID を付けずに置いたモジュール（id の無い `BEGIN_MODULE GoogleAgentSearch` や、id を渡さない `module('V2_GoogleAgentSearch')`）は、すべてデフォルト値で検索します。条件を変えたいときはモジュール ID を作ります。ルールごとのモジュール ID の設定にも対応します。

「条件設定」のキーワードは**グローバル**にします。ローカルのままだと、URL のキーワードではなくモジュール ID に固定したキーワード（空欄）で検索するため、何も表示されません。このモジュールが使う引数はキーワードだけなので、モジュール ID の編集画面では、それ以外の引数の欄がグレーになります。

| 項目 | キー | デフォルト値 | 説明 |
| --- | --- | --- | --- |
| 1 ページの件数 | `google_agent_search_page_size` | `10` | 1〜50。Google の上限は基本インデックスで 25、Advanced で 50 |
| 最大ページ数 | `google_agent_search_max_pages` | `10` | 1〜100。これより先のページへのリンクを出さない |
| スペル訂正 | `google_agent_search_spell_correction` | `auto` | `auto`（訂正して検索）/ `suggestion`（提案のみ）/ `off` |
| SafeSearch | `google_agent_search_safe_search` | `off` | `on` で有効 |
| 国コード | `google_agent_search_country_code` | | 2 文字（例: `jp`） |

## テンプレートの移行

### 標準テンプレート

`Json_2Tpl` を `GoogleAgentSearch` に書き換えます。モジュール ID に設定していた API の URL は不要になります。キーワードは URL コンテキスト（`%{KEYWORD}`）またはクエリ文字列の `keyword`、ページはクエリ文字列の `start` から読みます。

```html
<form action="%{BLOG_URL}search/" method="get">
  <input type="text" name="keyword" value="%{KEYWORD}">
  <button type="submit">検索</button>
</form>

<!-- BEGIN_MODULE GoogleAgentSearch -->

<!-- BEGIN error -->
<p>検索に失敗しました。時間をおいてお試しください。（{code}）</p>
<!-- END error -->

<!-- BEGIN spelling -->
<p>もしかして: {correctedQuery}</p>
<!-- END spelling -->

<!-- BEGIN searchInformation -->
<p>約 {formattedTotalResults} 件</p>
<!-- END searchInformation -->

<!-- BEGIN notFound -->
<p>「{searchTerms}」に一致するページは見つかりませんでした。</p>
<!-- END notFound -->

<!-- BEGIN items:loop -->
<article>
  <!-- BEGIN_IF [{image}/nem] --><img src="{image}" alt=""><!-- END_IF -->
  <h2><a href="{link}">{htmlTitle}[raw]</a></h2>
  <p>{htmlSnippet}[raw]</p>
  <p>{displayLink}</p>
</article>
<!-- END items:loop -->

<!-- BEGIN queries -->
<!-- BEGIN previousPage:loop -->
<a href="?keyword=%{KEYWORD}[url]&start={startIndex}">前へ</a>
<!-- END previousPage:loop -->
<!-- BEGIN nextPage:loop -->
<a href="?keyword=%{KEYWORD}[url]&start={startIndex}">次へ</a>
<!-- END nextPage:loop -->
<!-- END queries -->

<!-- BEGIN pager -->
<!-- BEGIN pages:loop -->
<!-- BEGIN_IF [{isCurrent}/nem] -->
<span>{page}</span>
<!-- ELSE -->
<a href="?keyword=%{KEYWORD}[url]&start={startIndex}">{page}</a>
<!-- END_IF -->
<!-- END pages:loop -->
<!-- END pager -->

<!-- END_MODULE GoogleAgentSearch -->
```

旧テンプレートとの違い:

- 画像は `pagemap` をたどらなくても `{image}`（og:image、無ければ cse_image）で取れます。`pagemap` も返った場合はそのまま出します。
- `htmlTitle` / `htmlSnippet` / `htmlFormattedUrl` は `<b>` と `<br>` 以外のタグを取り除いた HTML なので、`[raw]` で出力してかまいません。
- ブロックの中に、ルートにある変数（`{keyword}` / `{searchStatus}`）を書かないでください。標準テンプレートのエンジンは、ルートで値が決まった変数を含むブロックを、そのブロックが出力対象でなくても表示します。`notFound` の中では `{searchTerms}` を使います（ブロックの外なら `%{KEYWORD}` も使えます）。
- 真偽値（`isCurrent` / `isApplied` / `isStale`）は、標準テンプレートでは真が `1`、偽が空文字で出ます。条件は `[{isCurrent}/nem]` のように書きます。
- 複数ワードを URL エンコードするための `API_KEYWORD` の Hook は不要です（キーワードは JSON の本文で送るため）。

### Twig テンプレート

```twig
{% set search = module('V2_GoogleAgentSearch') %}

{% if search.searchStatus == 'error' %}
  <p>検索に失敗しました。（{{ search.error.code }}）</p>
{% elseif search.searchStatus == 'empty' %}
  <p>「{{ search.keyword }}」に一致するページは見つかりませんでした。</p>
{% endif %}

{% for item in search.items ?? [] %}
  <h2><a href="{{ item.link }}">{{ item.htmlTitle|raw }}</a></h2>
  <p>{{ item.htmlSnippet|raw }}</p>
{% endfor %}

{% for page in search.pager.pages ?? [] %}
  {% if page.isCurrent %}
    <span>{{ page.page }}</span>
  {% else %}
    <a href="?keyword={{ search.keyword|url_encode }}&start={{ page.startIndex }}">{{ page.page }}</a>
  {% endif %}
{% endfor %}
```

## 出力する変数

| 変数 | 内容 |
| --- | --- |
| `keyword` | 検索キーワード（空白を整え、200 文字まで） |
| `searchStatus` | `idle`（キーワード無し）/ `success` / `empty`（0 件）/ `error` |
| `error.code` | 失敗の種類（下表） |
| `isStale` | 上限超過のため古いキャッシュを返したとき `true` |
| `items[]` | `index` / `title` / `htmlTitle` / `link` / `displayLink` / `formattedUrl` / `htmlFormattedUrl` / `snippet` / `htmlSnippet` / `image` / `pagemap` |
| `notFound.searchTerms` | 0 件のときだけ出る（中身は検索キーワード） |
| `searchInformation` | `totalResults` / `formattedTotalResults`（Google の推定値） |
| `queries.request[]` | `searchTerms` / `startIndex` / `count` / `totalResults` |
| `queries.previousPage[]` / `queries.nextPage[]` | `startIndex` / `count`。前後のページがあるときだけ出る |
| `pager.pages[]` | `page` / `startIndex` / `isCurrent`（最大 10 件、最大ページ数まで） |
| `spelling` | `correctedQuery` / `htmlCorrectedQuery` / `isApplied`（スペル訂正があったときだけ） |

リンクは `http` / `https` の URL だけを出します。

### エラーコード

| コード | 意味 |
| --- | --- |
| `config_error` | 設定の不足・誤り（ID の形式、API キー・サービスアカウントキーが無い、キーのファイルを読めないなど） |
| `failed_precondition` | lite で公開ウェブサイト以外のエンジンを指定したなど、Google 側の前提条件を満たしていない |
| `quota_exceeded` | 上限超過（検索は 300 回/分）。キャッシュがあれば古い結果を返し、`isStale` を付ける |
| `auth_error` | API キー・サービスアカウントの認証や権限の失敗 |
| `invalid_argument` | リクエストの値が不正 |
| `not_found` | プロジェクト・エンジン・サービング設定が見つからない |
| `http_error` | 上記以外の HTTP エラー |
| `network_error` | 接続できない・タイムアウト |
| `invalid_response` | Google の応答を読めない |
| `unexpected_error` | 処理中の想定外のエラー |

失敗は監査ログに記録します（`quota_exceeded` は NOTICE、それ以外は WARNING）。同じブログ・同じ種類の失敗は 10 分に 1 件だけ記録し、通知メールが大量に送られないようにしています。

## セキュリティ

- API キーはサーバー側だけで使い、検索ページのテンプレートやブラウザには出しません。設定ページ（ブログの管理者だけが開けます）では伏せ字の入力欄に保存済みの値を入れて表示します。管理画面に保存したくない場合は環境変数で渡してください。
- API キーが漏れると、第三者がお客様の課金で検索できます。API の制限と IP アドレス制限を必ず付けてください。
- サービスアカウントキーは公開ディレクトリの外に置くことを推奨します。中に置く場合は、`.htaccess` などでブラウザから読めないようにしてください。
- 検索のたびの `userPseudoId` には、セッション Cookie のハッシュ（無ければ `anonymous`）を使います。Cookie を新しく発行することはありません。

## アンインストール

アンインストールすると、全ブログの設定（`google_agent_search_` で始まるコンフィグ）を削除します。テーブルは作りません。

## 未実装・未確認の事項

- **未実装**: エントリー保存時の再クロール通知（`recrawlUris`）、サマリー（AI の回答）表示、プロモート結果。
- **未確認**（Google Cloud の認証情報を使った実機での確認が必要）:
  - `pagemap` / og:image が Advanced website indexing で返るか（基本インデックスでは `pagemap.cse_thumbnail` が返ることを確認済み）
  - 深いページの `offset` の上限（最大ページ数のデフォルト値 10 の妥当性。2 ページ目の `offset` は確認済み）
  - `userPseudoId` を固定値にしたときの動作と品質への影響
- **確認済み**（2026-12-10、standard モード・基本インデックス・developer.a-blogcms.jp）: 応答の項目名（`derivedStructData` の `title` / `htmlTitle` / `link` / `displayLink` / `snippets`）、件数、ページ送り、スペル訂正の提案、モジュール ID ごとの件数

## 開発

`src/` が本体で、`extension/plugins/GoogleAgentSearch/` に置きます（同梱の `docker-compose.yml` はマウントしています）。

```
src/
├── ServiceProvider.php          # 設定ページ・モジュール選択肢・JS の登録、アンインストール
├── assets/module-edit.js        # モジュール ID の編集画面に、使う引数（キーワード）を登録する
├── GET/GoogleAgentSearch.php    # 標準テンプレート用モジュール
├── Modules/Get/V2/GoogleAgentSearch.php  # Twig 用モジュール
├── Services/                    # 検索の本体（単体テストの対象）
│   ├── SearchRunner.php         # a-blog cms のグローバル状態に触れる入口
│   ├── SearchService.php        # キャッシュとエラーの扱い
│   ├── Driver/                  # LiteDriver（searchLite）/ StandardDriver（search）
│   ├── Auth/                    # サービスアカウントのアクセストークン
│   ├── LegacyResponseMapper.php # 応答を旧 CSE の変数名にする
│   └── …
└── template/                    # 設定ページ（Twig）・モジュール選択肢・パンくず・変数表とスニペット
```

```bash
composer install
composer lint      # PHP_CodeSniffer
composer analyse   # PHPStan（level max）
composer test      # PHPUnit
composer check     # 上の 3 つ
```

PHPStan の `scanDirectories` と PHPUnit の `ACMS_ROOT` は、a-blog cms 本体の場所に合わせてください（ローカルでの上書きは git 管理外の `phpstan.neon` に書けます）。

### リリース

バージョンは `src/ServiceProvider.php` の `$version` で管理し、Git のタグとそろえます。

```bash
composer package             # build/GoogleAgentSearch.zip を作る
composer release:patch       # バージョンを上げてコミット・タグ付け
git push --follow-tags       # release.yml が zip を GitHub Release に公開
```

## ライセンス

MIT License（[LICENSE](LICENSE)）
