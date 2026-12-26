# AI のつなぎ方（MCP）

Claude Code・Claude Desktop・Codex などから台帳を読めます。AI ができる書き込みは、点検の記録・異常・報告書のまとめの**下書き**だけです。下書きは、人が画面で確かめるまで、期限・報告書・異常の一覧に入りません。許可・自治体の決まり・お客様・建物・看板の登録、変更、削除はできません。設定しなければ窓口は閉じています。

## 窓口から出さないもの

お客様の電話・メール・住所と窓口の人、建物の所在地、社内のメモ、写真と書類、使う人の一覧。

## サーバー側

```php
define('KT_API_TOKEN', '（php -r "echo bin2hex(random_bytes(32));" で作った文字列）');
```

窓口は `kkanbantenken.php?api=mcp`、合言葉は `X-KKANBAN-Token` の見出しで送ります。同じ接続元から10分に10回まちがえると、しばらく止まります。

## 手元の PC（Claude Code の例）

```sh
claude mcp add kkanbantenken \
  -e KKANBAN_URL=https://example.co.jp/kanban/kkanbantenken.php \
  -e KKANBAN_TOKEN=（サーバーに入れた合言葉） \
  -- php /path/to/kkanbantenken_mcp.php
```

URL は https にしてください。手元の PC にも PHP（curl の拡張つき）が要ります。

| 名前 | 内容 |
|---|---|
| `kt_summary` | 概要（許可・点検・有資格者の点検の期限、手当てがまだの異常、AI の下書きの数） |
| `kt_sites` / `kt_items` / `kt_item` | 建物と自治体／建物の看板の一覧／1枚の履歴 |
| `kt_permits` | 許可の期限と、更新の前にそろえるもの |
| `kt_due` | 点検の期限を過ぎた・近い・未確認の看板 |
| `kt_finds` / `kt_looks` | 異常と直し／お店の目視 |
| `kt_report` | 期間の報告書の材料 |
| `kt_draft_inspection` | 点検の記録の下書き |
| `kt_draft_finding` | 異常の下書き |
| `kt_draft_report` | 報告書のまとめの下書き |
| `kt_rules` | 自治体の表・決まり・確かめる先・条文の版と出どころ |

使い方の例：「3か月以内に許可の更新が要る看板を、お客様ごとに並べて」「12月の点検から、報告書のまとめを下書きして」「通行人から届いたこのメールを、異常の下書きにして（名前は入れないで）」

お客様の名前・建物の名前・点検の中身が AI のサービスに送られます。使う前に、会社の決まりと、お客様との約束を確かめてください。写真だけを AI に見せて、落ちるかどうかを決めさせないでください。
