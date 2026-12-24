<?php

namespace App\Services;

use App\Models\Merchant;
use App\Models\Setting;

/**
 * 注文の送料計算
 *
 * 管理画面「送料設定」の値（送料設定金額と都道府県別の送料）を使い、
 * 加盟店の住所の都道府県から送料を決める。送料の扱いを変えるときはここだけを直すこと。
 */
class ShippingFeeService
{
    /**
     * 加盟店の送料表を返す
     *
     * カート画面で個数を変えたときに JS でも同じ計算をするため、計算に使う値をまとめて返す。
     * 都道府県が住所から判別できないときは null（送料未確定。本部が注文詳細で入力する）。
     *
     * @return array{prefecture: string, threshold: int|null, under: int, over: int}|null
     */
    public static function tableFor(?Merchant $merchant): ?array
    {
        $prefecture = self::prefectureOf($merchant ? $merchant->address : null);
        if ($prefecture === null) {
            return null;
        }

        $fees = json_decode((string) Setting::getValue('shipping_fees', ''), true);
        $row = is_array($fees) && isset($fees[$prefecture]) && is_array($fees[$prefecture]) ? $fees[$prefecture] : [];

        $threshold = (string) Setting::getValue('shipping_threshold', '');

        return [
            'prefecture' => $prefecture,
            'threshold' => $threshold === '' ? null : (int) $threshold,
            'under' => (int) ($row['under'] ?? 0),
            'over' => (int) ($row['over'] ?? 0),
        ];
    }

    /**
     * 送料を計算する
     *
     * 税込の商品合計が送料設定金額「以下」なら under、「超えた」ら over。
     * 送料設定金額が空欄なら常に under。
     *
     * @param int $totalPrice 商品合計（税抜）
     * @return int|null 送料。都道府県が判別できないときは null
     */
    public static function calculate(?Merchant $merchant, int $totalPrice): ?int
    {
        $table = self::tableFor($merchant);
        if ($table === null) {
            return null;
        }

        return self::feeFromTable($table, (int) round($totalPrice * 1.1));
    }

    public static function feeFromTable(array $table, int $totalTaxIncluded): int
    {
        if ($table['threshold'] !== null && $totalTaxIncluded > $table['threshold']) {
            return $table['over'];
        }

        return $table['under'];
    }

    /**
     * 住所の先頭から都道府県を取り出す。見つからなければ null
     */
    public static function prefectureOf(?string $address): ?string
    {
        $address = preg_replace('/^[\s　]+/u', '', (string) $address);
        if ($address === '') {
            return null;
        }

        foreach (config('prefectures') as $prefecture) {
            if (mb_strpos($address, $prefecture) === 0) {
                return $prefecture;
            }
        }

        return null;
    }
}
