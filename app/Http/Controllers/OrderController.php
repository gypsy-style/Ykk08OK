<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\Product;
use App\Models\Category;
use App\Models\Merchant;
use App\Models\MerchantMember;
use App\Models\Order;
use App\Services\MerchantAccess;
use App\Services\ShippingFeeService;
use Carbon\Carbon;
use Illuminate\Support\Facades\URL;
use App\Services\ActivityLogService;
use App\Services\EmailNotificationService;
use App\Services\TestDataFilter;
use Illuminate\Contracts\View\View;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class OrderController extends Controller
{
    protected $activityLogService;
    protected $emailNotificationService;

    public function __construct(ActivityLogService $activityLogService, EmailNotificationService $emailNotificationService)
    {
        $this->activityLogService = $activityLogService;
        $this->emailNotificationService = $emailNotificationService;
    }

    /**
     * 一覧画面
     * @return View|Factory 
     * @throws BindingResolutionException 
     */
    public function list()
    {
        // 商品データを取得 (例: ページネーション)
        $categories = Category::with(['products' => function ($query) {
        $query->where('status', 'available')
              ->where(function($q){
                  $q->whereNull('single_sale_prohibited')->orWhere('single_sale_prohibited', 0);
              });
    }])->get();
        // 税込価格（10%）を表示用に付与
        $categories->each(function ($category) {
            $category->products->each(function ($product) {
                $product->price_with_tax = (int) round($product->price * 1.1);
            });
        });
        // dd($categories);

        // ビューにデータを渡す
        return view('order.list', compact('categories'));
    }

    /**
     * access_token から加盟店の member_rank を取得
     */
    public function getMemberRank(Request $request)
    {
        $accessToken = $request->input('access_token') ?? $request->input('accessToken');
        if (!$accessToken) {
            return response()->json(['error' => 'access_token is required'], 422);
        }

        $access = $this->merchantAccessFromToken($accessToken);
        if (!$access) {
            return response()->json(['error' => 'User not found or invalid token'], 404);
        }

        $merchant = $access->merchant;
        if (!$merchant) {
            return response()->json(['error' => 'Merchant not found'], 404);
        }

        return response()->json([
            'member_rank' => (int) ($merchant->member_rank ?? 1),
            // 注文画面はリッチメニューから全スタッフが開けるため、ここで出し分ける
            'can_order' => $access->can('can_order'),
        ]);
    }

    /**
     * カード画面
     * @param Request $request 
     * @return View|Factory 
     * @throws BindingResolutionException 
     */
    public function register(Request $request)
    {
        // 1. リクエストデータを取得
        $data = $request->all();
        // line_idを取得
        $accessToken = $data['access_token'] ?? null;
        if (!$accessToken) {
            return redirect()->route('order.list')->withErrors(['line_id' => 'アクセストークンが取得できませんでした。再度お試しください。']);
        }
        $profile = $this->getLineProfile($accessToken);
        if (!$profile) {
            return redirect()->route('order.list')->withErrors(['line_id' => 'LINEユーザー情報を取得できませんでした。']);
        }
        $line_id = $profile['line_id'];

        // ユーザー情報を渡す
        $user = User::where('line_id', $line_id)->first();
        if (!$user) {
            return redirect()->back()->withErrors(['line_id' => 'ユーザーが見つかりません。']);
        }
        $userId = $user->id;

        // 加盟店を特定（オーナー or メンバー）
        $access = MerchantAccess::forUser($user);
        if (!$access->can('can_order')) {
            return redirect()->route('order.list')->withErrors(['line_id' => '注文の権限がありません。サロンオーナーにご確認ください。']);
        }
        $merchant = $access->merchant;
        $memberRank = (int) ($merchant->member_rank ?? 1);

        // 2. item_number_{商品ID} フォーマットのデータを抽出
        $items = [];
        foreach ($data as $key => $value) {
            if ($value == 0) {
                continue;
            }
            if (preg_match('/^item_number_(\d+)$/', $key, $matches)) {
                $productId = $matches[1];
                $quantity = (int)$value;
                $items[$productId] = $quantity; // 商品ID => 個数 の形式で保存
            }
        }



        // 3. 商品情報を取得し、価格の合計を計算
        // ランク価格が空欄の商品はそのランクの会員には売らない
        $products = Product::whereIn('id', array_keys($items))
            ->with(['accessories'])
            ->get()
            ->filter(fn ($product) => $product->isAvailableForRank($memberRank))
            ->values();
        $totalPrice = 0;
        $totalQuantity = 0;

        foreach ($products as $product) {
            $productId = $product->id;
            $quantity = $items[$productId];
            $actualQuantity = $quantity * $product->unit_quantity; // 注文個数 × 商品入数
            $product->quantity = $quantity; // 各商品の個数を追加
            $product->actual_quantity = $actualQuantity; // 実際の個数を追加
            $unitPrice = $product->getPriceForRank($memberRank);
            $product->unit_price = $unitPrice; // 会員ランク適用後の単価（税抜）
            $product->subtotal = $unitPrice * $quantity; // 小計を計算（ランク価格）
            // 税込単価（10%）を表示用に付与
            $product->price_with_tax = (int) round($unitPrice * 1.1);
            $totalPrice += $product->subtotal; // 合計に加算
            $totalQuantity += $product->quantity; // 合計に加算
        }

        // 送料（管理画面の送料設定 × 加盟店住所の都道府県）。都道府県が判別できなければ未確定
        $shippingTable = ShippingFeeService::tableFor($merchant);
        $shippingFee = $shippingTable !== null
            ? ShippingFeeService::feeFromTable($shippingTable, (int) round($totalPrice * 1.1))
            : null;
        // 税込合計（10%）+ 送料
        $grandTotalTaxIncluded = (int) round($totalPrice * 1.1) + ($shippingFee ?? 0);

        // 4. ビューに渡す
        return view('order.register', [
            'line_id' => $line_id,
            'products' => $products,
            'totalPrice' => $totalPrice,
            'shippingFee' => $shippingFee,
            'shippingTable' => $shippingTable,
            'totalQuantity' => $totalQuantity,
            'user_id' => $userId,
            'grandTotalTaxIncluded' => $grandTotalTaxIncluded,
            'access_token' => $accessToken,
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->all();
        Log::alert(print_r($data, true));

        // ユーザー取得（access_token 必須。user_id だけで注文できると権限判定を素通りするため）
        $accessToken = $data['access_token'] ?? null;
        if (!$accessToken) {
            return response()->json(['error' => 'ユーザーが見つかりません'], 404);
        }
        $profile = $this->getLineProfile($accessToken);
        if (!$profile) {
            return response()->json(['error' => 'ユーザーが見つかりません'], 404);
        }
        $user = User::where('line_id', $profile['line_id'])->first();

        // 備考
        $memo = $data['memo'];

        if (!$user) {
            return response()->json(['error' => 'ユーザーが見つかりません'], 404);
        }
        $userId = $user->id;
        $access = MerchantAccess::forUser($user);
        $merchant = $access->merchant;
        if (!$merchant) {
            return response()->json(['error' => '対応する店舗が見つかりません'], 404);
        }
        if (!$access->can('can_order')) {
            return response()->json(['error' => '注文の権限がありません。サロンオーナーにご確認ください。'], 403);
        }

        $merchantId = $merchant->id;

        $agencyId = $merchant ? $merchant->agency_id : null;

        // 商品データ取得
        $items = [];
        foreach ($data as $key => $value) {
            if ($value == 0) continue;
            if (preg_match('/^item_number_(\d+)$/', $key, $matches)) {
                $productId = $matches[1];
                $items[$productId] = (int) $value;
            }
        }

        if (empty($items)) {
            return response()->json(['error' => '商品が選択されていません'], 400);
        }

        $memberRank = (int) ($merchant->member_rank ?? 1);

        // ランク価格が空欄の商品はそのランクの会員には売らない
        $products = Product::whereIn('id', array_keys($items))
            ->with('accessories')
            ->get()
            ->filter(fn ($product) => $product->isAvailableForRank($memberRank))
            ->values();
        if ($products->isEmpty()) {
            return response()->json(['error' => '商品が選択されていません'], 400);
        }
        $totalPrice = 0;

        foreach ($products as $product) {
            $unitPrice = $product->getPriceForRank($memberRank);
            $totalPrice += $unitPrice * $items[$product->id];
        }
        // 送料は注文時点の設定で確定保存する（設定を後で変えても過去の注文は変わらない）。
        // 都道府県が判別できないときは0で保存し、本部が注文詳細で入力する
        $shippingFee = ShippingFeeService::calculate($merchant, (int) $totalPrice) ?? 0;

        try {
            DB::beginTransaction();

            do {
                $orderNumber = Str::upper(Str::random(12)); // 12桁の英数字（大文字）
            } while (Order::where('order_number', $orderNumber)->exists());

            // 注文データを保存
            $order = Order::create([
                'order_number' => $orderNumber,
                'agency_id' => $agencyId,
                'merchant_id' => $merchantId,
                'user_id' => $userId,
                'total_price' => $totalPrice,
                'shipping_fee' => $shippingFee,
                'status' => 2, // 初期ステータス
                'memo' => $memo, 
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            // 注文詳細を保存
            foreach ($products as $product) {
                // メイン商品を登録（DBには実際の個数を保存）
                $actualQuantity = $items[$product->id];
                $unitPrice = $product->getPriceForRank($memberRank);
                DB::table('order_details')->insert([
                    'order_id' => $order->id,
                    'product_id' => $product->id,
                    'quantity' => $actualQuantity, // 注文個数 × 商品入数
                    'price' => $unitPrice,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                // 付属商品があれば価格0で別レコードとして登録
                if ($product->accessories && $product->accessories->count() > 0) {
                    foreach ($product->accessories as $accessory) {
                        // 付属商品のID（FK）を利用して登録
                        $accessoryProductId = $accessory->accessory_product_id;
                        if ($accessoryProductId) {
                            DB::table('order_details')->insert([
                                'order_id' => $order->id,
                                'product_id' => $accessoryProductId,
                                'quantity' => $accessory->quantity * $actualQuantity, // メイン商品の実際数量 × 付属商品の数量
                                'price' => 0, // 付属商品は価格0
                                'created_at' => now(),
                                'updated_at' => now(),
                            ]);
                        }
                    }
                }
            }

            // 注文作成のログを記録
            $this->activityLogService->logOrderCreated($order);

            // メール通知（テスト加盟店の注文では代理店に通知しない）
            if (!TestDataFilter::isTestMerchant($order->merchant)) {
                $this->emailNotificationService->sendOrderNotification($order);
            }

            DB::commit();

            return response()->json([
                'message' => '注文が正常に登録されました',
                'order_id' => $order->id,
                'total_price' => $totalPrice
            ], 200);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'error' => 'サーバーエラーが発生しました',
                'details' => $e->getMessage()
            ], 500);
        }
    }

    public function cancel(Request $request)
    {
        // 注文詳細を開ける人にだけ発行する署名付き URL で受け付ける
        if (!$request->hasValidSignature()) {
            return response()->json(['error' => 'このリンクの有効期限が切れています。注文履歴からもう一度開いてください。'], 403);
        }

        $order = Order::find($request->query('order'));
        if(!$order) {
            return response()->json(['error' => 'Order not found'], 404);
        }

        // UI は代理店未処理（status 1）のときだけキャンセルを出すので、サーバー側でも合わせる
        if ((int) $order->status !== 1) {
            return response()->json(['error' => 'この注文はキャンセルできません。'], 422);
        }

        // 変更前の値を保存
        $oldValues = $order->toArray();

        try {
            $order->update(['status' => 9]); // キャンセル

            // 変更後の値を取得
            $newValues = $order->toArray();

            // キャンセルのログを記録
            $this->activityLogService->log(
                'order_cancelled',
                $order,
                $oldValues,
                $newValues,
                '注文がキャンセルされました'
            );

            return response()->json([
                'success' => true,
            ]);
        } catch(\Exception $e) {
            return response()->json(['error'=>'error:'.$e->getMessage()],500);
        }
    }

    public function history(Request $request)
    {

        // HTML を生成して返す
        return view('order.history');
    }

    public function detail(Request $request, Order $order)
    {
        // 履歴を見られる人にだけ発行する署名付き URL で開かせる（注文 ID の数字を変えて他店の注文を見られないように）
        if (!$request->hasValidSignature()) {
            return response()->view('merchants.invoice_expired', [
                'title' => '注文詳細',
                'message' => 'このリンクの有効期限が切れています。注文履歴からもう一度開いてください。',
            ], 403);
        }

        $order->load('details.product', 'merchant', 'agency');
        $cancelUrl = URL::temporarySignedRoute('order.cancel', Carbon::now()->addDay(), ['order' => $order->id]);
        return view('order.detail', compact('order', 'cancelUrl'));
    }

    public function logMessageFailed(Request $request)
    {
        Log::warning('注文完了メッセージのトーク送信に失敗', [
            'order_id' => $request->input('order_id'),
            'in_client' => $request->input('in_client'),
            'error' => Str::limit((string) $request->input('error'), 300),
        ]);

        return response()->json(['status' => 'ok']);
    }

    public function getOrderHistory(Request $request)
    {
        $data = $request->all();
        // リクエストのバリデーション
        $access = $this->merchantAccessFromToken($data['accessToken'] ?? null);
        if (!$access) {
            return response()->json(['error' => 'User not found or invalid token'], 404);
        }

        $merchant = $access->merchant;
        if (!$merchant) {
            return response()->json(['error' => '対応する店舗が見つかりません'], 404);
        }

        // 履歴は liff.js が返した HTML をそのまま表示するので、権限がなければメッセージの HTML を返す
        if (!$access->can('can_view_order_history')) {
            $html = view('order.partials.no_permission', [
                'message' => '注文履歴を見る権限がありません。サロンオーナーにご確認ください。',
            ])->render();
            return response()->json(['html' => $html]);
        }

        $merchant_id = $merchant->id;

        // ユーザーIDから加盟店情報を取得

        // 加盟店ごとの注文履歴を取得
        $orders = Order::where('merchant_id', $merchant_id)
            ->with('details.product')
            ->orderBy('created_at', 'desc') // 追加: created_at を降順でソート
            ->get();

        // 表示用に税込注文合計を付与（商品合計税込 + 送料）
        $orders->each(function ($order) {
            $order->total_price_included = (int) round($order->total_price * 1.1) + ($order->shipping_fee ?? 0);
            // 注文詳細は本人確認のため署名付き URL で開かせる
            $order->detail_url = URL::temporarySignedRoute('order.detail', Carbon::now()->addDay(), ['order' => $order->id]);
        });

        // BladeでHTMLをレンダリング
        $html = $this->renderDetailHtml($orders);


        return response()->json(['html' => $html]);
    }

    public function renderDetailHtml($orders)
    {
        return view('order.partials.history', compact('orders'))->render();
    }
}
