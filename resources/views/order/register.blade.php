@extends('layouts.app')
@section('title', 'ご注文内容確認')
@section('content')
<script>
	// 基本設定 ///////////////////////////////////////
	var tax = 1;
	var priceFlag = 1;
	var deliPrice = 500;
	var deliMaxPrice = 8000;
	var deliDisp = 0;
</script>
<div class="lmf-container">
	<div class="lmf-title_block tall">
		<h1 class="title">ご注文内容確認</h1>
	</div>
	<main class="lmf-main_contents">
		<section class="lmf-content">
			<form id="order_regist">
				<input type="hidden" name="user_id" value="{{ $user_id }}">
				<input type="hidden" name="access_token" id="liff_access_token" value="{{ $access_token ?? '' }}">
				@csrf
				<div class="lm-form_block lmf-white_block">
					<h2 class="lmf-title_sub">注文内容</h2>
					<ul class="lmf-item_list vartical">
						@foreach ($products as $product)
						<li data-cate="cate2">
							<div class="item_wrap">
								<figure class="item_fig">
									<img src="{{ asset('storage/' . $product->product_image) }}" alt="" />
								</figure>
								<div class="item_info">
									<span class="item_name">{{ $product->product_name }}</span>
									<div class="item_cartin">
										<b class="item_price">{{ number_format($product->unit_price) }}円</b>
										<button class="del">削除</button> <button type="button" class="minus">－</button><input data-name="{{ $product->product_name }}" data-pid="{{ $product->product_code }}" data-price="{{ $product->unit_price }}" data-price-tax="{{ $product->price_with_tax }}" name="item_number_{{ $product->id }}" type="text" value="{{$product->quantity}}"><button type="button" class="plus">＋</button>
									</div>
								</div>
							</div>
						</li>
						@endforeach
					</ul>
					<div class="lmf-order_postage">
						{{-- 元のコンテンツはコメントアウト --}}
						{{-- <div class="lmf-title_sub">送料について</div> --}}
						{{-- <ul class="lmf-postage_list"> --}}
						{{--    <li><em class="name">アマテラス</em><span class="postage">3本以上で送料無料</span></li> --}}
						{{--    <li><em class="name">ツクヨミ100g</em><span class="postage">5本以上で送料無料</span></li> --}}
						{{--    <li><em class="name">ツクヨミ300g</em><span class="postage">3本以上で送料無料</span></li> --}}
						{{-- </ul> --}}
						{{-- <div class="attn">送料は注文後に確定します</div> --}}

						@php
							$cartNotice = \App\Models\Setting::getValue('cart_notice', '');
						@endphp
						@if (trim(strip_tags($cartNotice)) !== '')
							<div class="lmf-cart_notice">{!! $cartNotice !!}</div>
						@endif
					</div>
					@php
					// 送料は消費税に含めない（送料設定は税込で入力されている）
					$taxAmount = (int) round($totalPrice * 1.1) - $totalPrice;
					@endphp
					<div class="lmf-order_total">
						<b class="label">小計</b><span class="quantity">[{{$totalQuantity}}点]</span><b class="item_price sub_total_price">{{ number_format($totalPrice) }}円</b>
					</div>
					<div class="lmf-order_costs">
						<p>送料：<span class="shipping_price">{{ $shippingFee === null ? '未確定' : number_format($shippingFee) . '円' }}</span><br>
							消費税（10%）：<span class="tax_price">{{ number_format($taxAmount) }}</span>円</p>
					</div>
					<div class="lmf-order_total">
						<b class="label">合計</b><span class="quantity">[{{$totalQuantity}}点]</span><b class="item_price grand_total_price">{{ number_format($grandTotalTaxIncluded) }}円</b>
					</div>
					<div class="lmf-btn_box btn_gy">
						<button type="button">追加注文</button>
					</div>
				</div>
				<div class="lm-form_block lmf-white_block">
					<dl class="lmf-form_box">
						<dt>備考</dt>
						<dd><textarea name="memo" rows="3"></textarea></dd>
					</dl>

					<p class="mT20">下記ボタンを押すとトークに送信されます。<br>内容をご確認の上ボタンを押してください。</p>
					<div class="lmf-btn_box btn_red mT20">
						<button type="submit">注文する</button>
					</div>


				</div>
			</form>
		</section>
	</main>
</div><!-- /.lmf-container -->
<script>
	document.addEventListener("DOMContentLoaded", function() {
		document.getElementById("order_regist").addEventListener("submit", function(event) {
			event.preventDefault();

			const formData = new FormData(this);
			const submitBtn = document.querySelector('#order_regist button[type="submit"]');

			submitBtn.disabled = true;
			submitBtn.textContent = '送信中...';

			fetch("{{ route('order.store') }}", {
					method: "POST",
					headers: {
						"X-CSRF-TOKEN": document.querySelector('input[name="_token"]').value
					},
					body: formData
				})
				.then(response => {
					if (!response.ok) {
						return response.json().then(data => {
							throw data;
						});
					}
					return response.json();
				})
				.then(data => {
					alert("注文が正常に送信されました！");
					localStorage.removeItem('cartData');
					document.getElementById('order_regist').reset();

					window.location.href = `https://liff.line.me/{{ env('LIFF_ID_ORDER_HISTORY') }}`;
				})
				.catch(error => {
					alert("エラーが発生しました: " + (error.error || error.message || "不明なエラー"));
					submitBtn.disabled = false;
					submitBtn.textContent = '注文する';
				});
		});
	});

	$(document).ready(function() {

		// 追加注文
		$(document).ready(function() {
			$('#order_regist .btn_gy button').click(function() {
				let cartData = [];

				$('.lmf-item_list li').each(function() {
					let item = {
						product_id: $(this).find('input').data('pid'),
						name: $(this).find('.item_name').text(),
						price: $(this).find('input').data('price-tax'), // 注文一覧は税込で合計するため税込単価を渡す
						quantity: $(this).find('input').val(),
						image: $(this).find('img').attr('src'),
					};
					cartData.push(item);
				});

				// localStorage にカート情報を保存
				localStorage.setItem('cartData', JSON.stringify(cartData));

				// 追加注文ページへ遷移
				window.location.href = "{{ route('order.list') }}";
			});
		});

		// 削除ボタンをクリックしたときの処理
		$('.del').click(function(event) {
			event.preventDefault(); // デフォルトの動作を防ぐ

			let cate2Element = $(this).closest('li[data-cate="cate2"]'); // 直近の data-cate="cate2" を持つ li を取得
			cate2Element.remove(); // 画面から削除

			updateTotalPrice(); // 合計金額を更新
		});

		// 入力欄が変更されたら合計金額を更新
		$('.item_cartin input').on('change', function() {
			updateTotalPrice();
		});

		// 送料表（都道府県が判別できない加盟店は null）
		const shippingTable = @json($shippingTable);

		// 合計金額を更新する関数
		function updateTotalPrice() {
			let total = 0;
			let totalQuantity = 0;

			$('.lmf-item_list li').each(function() {
				let price = $(this).find('input').data('price');
				let quantity = parseInt($(this).find('input').val());

				if (!isNaN(quantity)) {
					total += price * quantity;
					totalQuantity += quantity;
				}
			});

			// 送料（サーバーの ShippingFeeService::feeFromTable と同じ計算）
			// 税込商品合計が送料設定金額以下なら under、超えたら over。都道府県不明なら未確定
			let totalTaxIncluded = Math.round(total * 1.1);
			let shippingFee = null;
			if (shippingTable) {
				shippingFee = (shippingTable.threshold !== null && totalTaxIncluded > shippingTable.threshold)
					? shippingTable.over
					: shippingTable.under;
			}
			// 税込合計（10%）+ 送料
			let grandTotalTaxIncluded = totalTaxIncluded + (shippingFee || 0);
			let taxAmount = totalTaxIncluded - total;

			$('.lmf-order_total .quantity').text("[" + totalQuantity + "点]");
			$('.shipping_price').text(shippingFee === null ? '未確定' : shippingFee.toLocaleString() + "円");
			$('.sub_total_price').text(total.toLocaleString() + "円");
			$('.grand_total_price').text(grandTotalTaxIncluded.toLocaleString() + "円");
			$('.tax_price').text(taxAmount.toLocaleString());
		}

		// プラスボタン（＋）をクリック
		// $(document).off('click', '.plus').on('click', '.plus', function(event) {
		// 	event.preventDefault();
		// 	let inputField = $(this).siblings('input');
		// 	let currentQuantity = parseInt(inputField.val());

		// 	if (!isNaN(currentQuantity)) {
		// 		inputField.val(currentQuantity + 1);
		// 		updateTotalPrice();
		// 	}
		// });

		// // マイナスボタン（－）をクリック
		// $(document).off('click', '.minus').on('click', '.minus', function(event) {
		// 	event.preventDefault();
		// 	let inputField = $(this).siblings('input');
		// 	let currentQuantity = parseInt(inputField.val());

		// 	if (!isNaN(currentQuantity) && currentQuantity > 1) {
		// 		inputField.val(currentQuantity - 1);
		// 		updateTotalPrice();
		// 	}
		// });

		// 入力欄の値が変更されたときに合計金額を更新
		$('.item_cartin input').on('input', function() {
			let newValue = parseInt($(this).val());
			if (isNaN(newValue) || newValue < 1) {
				$(this).val(1); // 1未満は1にリセット
			}
			updateTotalPrice();
		});
	});
</script>
@endsection
@push('scripts')
<script>
	window.LIFF_ID = "{{ config('app.order_liff_id') }}";
</script>
@vite(['resources/js/liff_order_register.js'])
@endpush