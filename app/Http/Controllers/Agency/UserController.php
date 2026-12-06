<?php

namespace App\Http\Controllers\Agency;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\Merchant;
use App\Models\MerchantMember;
use App\Services\TestDataFilter;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use App\Services\LineRichMenuService;

class UserController extends Controller
{
    /**
     * ログイン中の代理店の加盟店に属するユーザー（オーナーまたはスタッフ）か
     * （URL の ID を変えて他の代理店のユーザーを削除・変更できないように）
     *
     * @param User $user
     * @return bool
     */
    private function belongsToOwnAgency(User $user)
    {
        $agencyId = auth('agencies')->id();

        return Merchant::where('agency_id', $agencyId)->where('user_id', $user->id)->exists()
            || MerchantMember::where('user_id', $user->id)
                ->whereHas('merchant', function ($q) use ($agencyId) {
                    $q->where('agency_id', $agencyId);
                })
                ->exists();
    }

    /**
     * ユーザー一覧表示
     */
    public function index()
    {
        $agency = auth()->user(); // ログインしている代理店を取得
        $agency_id = $agency->id;
        

        // dd($agency);
        if (!$agency) {
            abort(403, 'Unauthorized');
        }

        // 代理店に紐づく加盟店の `user_id` を取得

        $userIds = TestDataFilter::excludeMerchantRows(Merchant::where('agency_id', $agency->id))->pluck('user_id')->filter();

        // その `user_id` に該当するユーザー情報を取得
        $users = User::whereIn('id', $userIds)
            ->select('id', 'name', 'line_id','richmenu_id')
            ->paginate(10);

        return view('agencies.users.index', compact('users'));
    }

    /**
     * ユーザー削除
     */
    public function destroy($id)
    {
        try {
            $user = User::findOrFail($id);
            if (!$this->belongsToOwnAgency($user)) {
                return redirect()->back()->withErrors(['error' => 'ユーザーが見つかりません。']);
            }
            $user->delete();
            return redirect()->route('agencies.users.index')->with('success', 'ユーザーを削除しました。');
        } catch (Exception $e) {
            Log::error('User deletion error', ['exception' => $e->getMessage()]);
            return redirect()->back()->withErrors(['error' => '削除に失敗しました。']);
        }
    }

    /**
     * 非同期でリッチメニューをアップデート
     * @param Request $request 
     * @param User $user 
     * @return JsonResponse 
     * @throws MassAssignmentException 
     * @throws BindingResolutionException 
     */
    public function updateRichmenu(LineRichMenuService $lineRichMenuService, Request $request, User $user)
    {
        if (!$this->belongsToOwnAgency($user)) {
            return response()->json(['success' => false, 'message' => 'ユーザーが見つかりません。'], 404);
        }

        $request->validate([
            'richmenu_id' => 'required|string',
        ]);

        $richmenu_id = $request->input('richmenu_id');
        $user_id = $user->id;

        // ユーザーIDから line_id を取得
        $line_id = $user->line_id;

        if (!$line_id) {
            return response()->json(['success' => false, 'message' => 'ユーザーのLINE IDが見つかりません。'], 400);
        }

        try {
            // ユーザーのリッチメニューIDを更新
            $user->update([
                'richmenu_id' => $richmenu_id,
            ]);

            // リッチメニュー更新
            $richmenu_value = (\App\Services\RichMenuSlots::isSlot($richmenu_id) ? $lineRichMenuService->slotMenuIdFor($richmenu_id, $user) : null); // 環境変数から適切に取得
            if (!$richmenu_value) {
                return response()->json(['success' => false, 'message' => 'リッチメニューの設定が見つかりません。'], 400);
            }
            Log::alert(print_r($user,true));

            $result = $lineRichMenuService->switchRichMenu($line_id, $richmenu_value);
            // Log::alert(print_r($result,true));

            if (!$result || $result['status'] == 'error') {
                return response()->json(['success' => false, 'message' => 'リッチメニューの更新に失敗しました。'], 500);
            }

            return response()->json(['success' => true, 'message' => 'リッチメニューが更新されました！']);
        } catch (Exception $e) {
            Log::error('リッチメニュー更新エラー', ['exception' => $e->getMessage()]);
            return response()->json(['success' => false, 'message' => 'リッチメニューの更新中にエラーが発生しました。'], 500);
        }
    }
}
