<?php

namespace App\Http\Controllers\Agency;

use App\Http\Controllers\Controller;
use App\Models\Merchant;
use App\Models\User;
use App\Services\LineRichMenuService;
use App\Services\MerchantRegisteredNotifier;
use App\Services\TestDataFilter;
use Illuminate\Http\Request;
use Exception;
use Illuminate\Http\RedirectResponse;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Validation\Rule;
use InvalidArgumentException;
use Symfony\Component\Routing\Exception\RouteNotFoundException;

class MerchantController extends Controller
{
    /** 代理店が登録・更新できる項目（agency_id と is_test は含めない） */
    private const EDITABLE_FIELDS = [
        'name',
        'name_kana',
        'merchant_code',
        'campaign_code',
        'status',
        'member_rank',
        'postal_code1',
        'postal_code2',
        'address',
        'phone',
        'bank_account_name',
        'user_id',
    ];

    /**
     * ログイン中の代理店ID
     *
     * @return int
     */
    private function agencyId()
    {
        return auth('agencies')->id();
    }

    /**
     * ログイン中の代理店の加盟店だけに絞ったクエリ
     * （URL の ID を変えて他の代理店の加盟店を編集・削除できないように）
     *
     * @return \Illuminate\Database\Eloquent\Builder
     */
    private function ownMerchants()
    {
        return Merchant::where('agency_id', $this->agencyId());
    }

    public function index()
    {
        // ログイン中のagency_idを取得
        $agencyId = auth('agencies')->user()->id;

        // agency_idで絞り込みを追加
        $merchants = TestDataFilter::excludeMerchantRows(Merchant::where('agency_id', $agencyId))->get();

        return view('agencies.merchants.index', compact('merchants'));
    }

    public function invite()
    {
        // LIFF URL取得
        $agencyId = auth('agencies')->user()->id;
        // 登録フローは「ユーザー登録 → サロン登録」なので、入口はユーザー登録LIFF。
        // 登録完了後に agency_id を付けたままサロン登録へ進む（user/register.blade.php）
        $liff = config('app.register_liff_id');
        $inviteUrl = 'https://liff.line.me/' . $liff . '?agency_id=' . $agencyId;
        return view('agencies.merchants.invite', compact('inviteUrl'));
    }

    public function create()
    {
        return view('agencies.merchants.create');
    }

    public function store(Request $request, MerchantRegisteredNotifier $notifier)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'name_kana' => ['nullable', 'string', 'max:255', 'regex:/\A[ぁ-ゖ]/u'],
            'merchant_code' => [
                'required',
                'string',
                'max:255',
                Rule::unique('merchants', 'merchant_code'),
            ],
            'campaign_code' => 'nullable|string|max:255',
            'status' => 'required|integer|in:1,2',
            'member_rank' => 'required|integer|in:1,2,3,4,5',
            'postal_code1' => 'required|string|max:3',
            'postal_code2' => 'required|string|max:4',
            'address' => 'required|string|max:255',
            'phone' => 'required|string|max:15',
            'bank_account_name' => 'nullable|string|max:1000',
            'user_id' => 'required|integer|exists:users,id',
        ], [
            'name_kana.regex' => 'ふりがなはひらがなで始めてください。',
        ]);

        // 画面の入力項目だけを保存し、代理店はログイン中の代理店に固定する
        // （$request->all() だと agency_id や is_test を書き換えて送れてしまう）
        $merchant = Merchant::create(array_merge(
            $request->only(self::EDITABLE_FIELDS),
            ['agency_id' => $this->agencyId()]
        ));

        $notifier->notify($merchant);

        return redirect()->route('agencies.merchants.index')->with('success', '加盟店を登録しました。');
    }

    public function edit($id)
    {
        $merchant = $this->ownMerchants()->findOrFail($id);
        return view('agencies.merchants.edit', compact('merchant'));
    }

    public function update(LineRichMenuService $lineRichMenuService, Request $request, $id)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'name_kana' => ['nullable', 'string', 'max:255', 'regex:/\A[ぁ-ゖ]/u'],
            'merchant_code' => [
                'required',
                'string',
                'max:255',
                Rule::unique('merchants', 'merchant_code')->ignore($id),
            ],
            'campaign_code' => 'nullable|string|max:255',
            'status' => 'required|integer|in:1,2',
            'member_rank' => 'required|integer|in:1,2,3,4,5',
            'postal_code1' => 'required|string|max:3',
            'postal_code2' => 'required|string|max:4',
            'address' => 'required|string|max:255',
            'phone' => 'required|string|max:15',
            'bank_account_name' => 'nullable|string|max:1000',
            'user_id' => 'required|integer|exists:users,id',
        ], [
            'name_kana.regex' => 'ふりがなはひらがなで始めてください。',
        ]);

        $merchant = $this->ownMerchants()->findOrFail($id);
        $merchant->update($request->only(self::EDITABLE_FIELDS));

        // user_id から line_id を取得
        $user_id = $request->input('user_id');
        $user = User::find($request->input('user_id'));

        if (!$user || !$user->line_id) {
            return response()->json([
                'success' => false,
                'error' => 'LINE IDが見つかりません。'
            ], 404);
        }

        $line_id = $user->line_id;

        // ステータスによって処理を分岐
        $status = $request->input('status');


        if ($status == 1) {
            // ステータスが 1 の場合richmenu_4に
            $richmenu_id = $lineRichMenuService->slotMenuIdFor('RICHMENU_ID_4', $user);
            $richmenu_name = 'RICHMENU_ID_4';
        } elseif ($status == 2) {
            // ステータスが 2 の場合richmenu_3に
            $richmenu_id = \App\Services\RichMenuSlots::id('RICHMENU_ID_3');
            $richmenu_name = 'RICHMENU_ID_3';
        }
        $result = $lineRichMenuService->switchRichMenu($line_id, $richmenu_id);


        $user->update(['richmenu_id' => $richmenu_name]);

        return redirect()->route('agencies.merchants.index')->with('success', '加盟店情報を更新しました。');
    }

    /**
     * 倫理削除
     * 削除したらリッチメニューも更新
     * @param LineRichMenuService $lineRichMenuService 
     * @param mixed $id 
     * @return RedirectResponse 
     * @throws InvalidArgumentException 
     * @throws Exception 
     * @throws BindingResolutionException 
     * @throws RouteNotFoundException 
     */
    public function destroy(LineRichMenuService $lineRichMenuService, $id)
    {
        $richmenu_2 = \App\Services\RichMenuSlots::id('RICHMENU_ID_2');
        $merchant = $this->ownMerchants()->findOrFail($id);
        $merchant_id = $merchant->id;
        $owner_id = $merchant->user_id;
        $owner = User::find($owner_id);
        $owner_line_id = $owner->line_id;
        // 店舗オーナーのリッチメニューを変更
        if ($owner && $owner->line_id) {
            $lineRichMenuService->switchRichMenu($owner->line_id, $richmenu_2);
            $owner->update(['richmenu_id' => 'RICHMENU_ID_2']);
        }
        // 店舗データを削除
        $merchant->delete();

        // 加盟店に紐づいているメンバーを取得
        $members = User::where('merchant_id', $merchant_id)->get();
        foreach ($members as $member) {
            if ($member->line_id) {
                // メンバーのrichmenuを2に変更
                $lineRichMenuService->switchRichMenu($member->line_id, $richmenu_2);
                $member->update(['richmenu_id' => 'RICHMENU_ID_2']);
            }
        }
        return redirect()->route('agencies.merchants.index')->with('success', '加盟店を削除しました。');
    }

    /**
     * 削除したデータの復元
     * @param mixed $id 
     * @return RedirectResponse 
     * @throws ModelNotFoundException 
     * @throws BindingResolutionException 
     * @throws RouteNotFoundException 
     */
    public function restore($id)
    {
        $merchant = $this->ownMerchants()->onlyTrashed()->findOrFail($id);
        $merchant->restore(); // 論理削除を解除

        return redirect()->route('agencies.merchants.index')->with('success', '加盟店を復元しました。');
    }
}
