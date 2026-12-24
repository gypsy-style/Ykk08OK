@extends('admin.layouts.app')

@section('title', '注文詳細')

@php
function getStatusText($status) {
switch($status) {
case 1: return '代理店未処理';
case 2: return '本部未処理';
case 3: return '本部処理済み';
case 4: return '保留';
case 5: return '発送待ち';
case 6: return '発送済み';
case 9: return 'キャンセル';
default: return '不明なステータス';
}
}

function getActionText($action) {
switch($action) {
case 'order_status_updated': return 'ステータス変更';
case 'order_created': return '注文作成';
case 'order_updated': return '注文更新';
case 'order_deleted': return '注文削除';
case 'order_cancelled': return '注文キャンセル';
case 'order_shipped_at_updated': return '発送日変更';
default: return $action;
}
}
@endphp

@section('content')

<section class="lma-content">
	<div class="lma-main_head">
		<div class="lma-title_block">
			<h2>受注詳細</h2>
		</div>
	</div>
	<div class="lma-content_block order_detail">
		<dl class="lma-orderinfo_list">
			<dt>受注日</dt>
			<dd>{{ $order->created_at }}</dd>
			<dt>発注店舗</dt>
			<dd>{{ optional($order->merchant)->name }}</dd>
			<dt>住所</dt>
			<dd>{{ optional($order->merchant)->postal_code1 && optional($order->merchant)->postal_code2 ? '〒' . $order->merchant->postal_code1 . '-' . $order->merchant->postal_code2 . ' ' : '' }}{{ optional($order->merchant)->address }}</dd>
			<dt>電話番号</dt>
			<dd>{{ optional($order->merchant)->phone }}</dd>
			@if((int) $order->status === 6)
			<dt>発送日</dt>
			<dd>
				<div style="display:flex; flex-wrap:wrap; align-items:center; gap:6px;">
					<input type="date" id="shipped-date-input" value="{{ optional($order->shipped_at)->format('Y-m-d') }}" max="{{ now()->format('Y-m-d') }}" style="padding:4px 8px; border:1px solid #aaa; border-radius:4px; background:#fff; color:#333; font-size:16px;">
					<button type="button" id="shipped-date-save" style="padding:4px 12px; background:#4a90d9; color:#fff; border:none; border-radius:4px; font-size:14px; cursor:pointer; white-space:nowrap;">変更</button>
				</div>
				<p style="margin:4px 0 0; font-size:12px; color:#666;">請求は発送日の月に計上されます（現在：{{ optional($order->shipped_at)->format('Y年n月') ?? '未設定' }}分）</p>
			</dd>
			@endif
		</dl>
		<div class="lma-detail_wrap">
			<table class="lma-detail_tbl">
				<tbody>
					@php
					$totalQuantity = 0;
					$taxAmount = (int) round(($order->total_price ?? 0) * 1.1) - ($order->total_price ?? 0);
					@endphp
					@foreach ($order->details as $detail)
					@php
					$totalQuantity += $detail->quantity;
					@endphp
					<tr>
						<th>{{ $detail->product->product_name }}</th>
						<td>{{ $detail->quantity }} </td>
						<td>{{ number_format($detail->price) }}円</td>
					</tr>
					@endforeach
					<tr>
						<th>送料</th>
						<td></td>
						<td>
							@if($order->status === 2)
								<div style="display:flex; flex-wrap:wrap; align-items:center; justify-content:flex-end; gap:6px; white-space:normal;">
									<span style="white-space:nowrap;"><input type="number" inputmode="numeric" id="shipping-fee-input" value="{{ $order->shipping_fee }}" min="0" style="width:80px; max-width:100%; padding:4px 8px; border:1px solid #aaa; border-radius:4px; background:#fff; color:#333; font-size:16px;">円</span>
									<button type="button" id="shipping-fee-save" style="padding:4px 12px; background:#4a90d9; color:#fff; border:none; border-radius:4px; font-size:14px; cursor:pointer; white-space:nowrap;">保存</button>
								</div>
								@if(\App\Services\ShippingFeeService::prefectureOf(optional($order->merchant)->address) === null)
									<p style="margin:4px 0 0; color:#c0392b; font-size:12px; white-space:normal; text-align:right;">住所から都道府県を判定できないため、送料が自動で入っていません</p>
								@endif
							@else
								{{ $order->shipping_fee }}円
							@endif
						</td>
					</tr>
					<!-- 消費税 -->
					<tr>
						<th>消費税（10%）</th>
						<td></td>
						<td>{{ number_format($taxAmount) }}円</td>
					</tr>
				</tbody>
				<tfoot>
					<tr>
						<th>合計</th>
						<td>{{$totalQuantity }}</td>
						<td id="grand-total-cell">{{ number_format((int) round(($order->total_price ?? 0) * 1.1) + ($order->shipping_fee ?? 0)) }}円</td>
					</tr>
				</tfoot>
			</table>
			<div class="lma-detail_note">
				<p>備考：{{ $order->memo }}</p>
			</div>
			@if($order->status === 2)
			<button type="button" id="order-confirm" style="display:block; width:100%; margin-top:12px; padding:12px; background:#2e8b57; color:#fff; border:none; border-radius:4px; font-size:15px; font-weight:bold; cursor:pointer;">送料を確定して発送待ちにする</button>
			@endif
		</div>

		<div class="lma-copy_wrap">
			<pre id="order-copy-text" style=" border:1px solid #ddd; border-radius:4px; padding:12px; font-size:13px; line-height:1.8; white-space:pre-wrap; word-break:break-all;">{{ $copyText }}</pre>
			<button type="button" id="copy-btn" style="margin-top:8px; padding:6px 16px; background:#4d6684; color:#fff; border:none; border-radius:4px; font-size:13px; cursor:pointer;">テキストをコピー</button>
		</div>

		<div class="lma-log_wrap">
			<h3 class="lma-title_sub">操作ログ</h3>

			@if($logs->count() > 0)
			<ul class="lma-log_list">
				@foreach($logs as $log)
				<li>
					<div class="log-header">
						<span class="log-date">{{ $log->created_at->format('Y/m/d H:i:s') }}</span>
						<span class="log-action">{{ getActionText($log->action) }}</span>
						@if($log->user)
						<span class="log-user">操作者: {{ $log->user->name ?? $log->user->line_id ?? '不明' }}</span>
						@endif
					</div>
					<div class="log-content">
						@if($log->old_status !== null && $log->new_status !== null)
						<div class="status-change">
							<span class="status-old">{{ getStatusText($log->old_status) }}</span>
							<span class="status-arrow">→</span>
							<span class="status-new">{{ getStatusText($log->new_status) }}</span>
						</div>
						@elseif($log->old_status !== null)
						<div class="status-change">
							<span class="status-old">変更前: {{ getStatusText($log->old_status) }}</span>
						</div>
						@elseif($log->new_status !== null)
						<div class="status-change">
							<span class="status-new">変更後: {{ getStatusText($log->new_status) }}</span>
						</div>
						@endif
						@if($log->description)
						<div class="log-description">{{ $log->description }}</div>
						@endif
					</div>
				</li>
				@endforeach
			</ul>
			@else
			<div class="no-logs">
				<p>この注文の操作ログはありません。</p>
			</div>
			@endif
		</div>

		<div class="lma-modifi_btns">

			<div class="lma-select_box">
				<label class="label">ステータス</label>
				<select class="form-select status-dropdown" data-order-id="{{ $order->id }}">
					<option value="2" {{ $order->status == 2 ? 'selected' : '' }}>本部未処理</option>
					@if ($order->status == 3)
					<option value="3" selected>本部処理済み（旧）</option>
					@endif
					<option value="5" {{ $order->status == 5 ? 'selected' : '' }}>発送待ち</option>
					<option value="6" {{ $order->status == 6 ? 'selected' : '' }}>発送済み</option>
					<option value="4" {{ $order->status == 4 ? 'selected' : '' }}>保留</option>
					<option value="9" {{ $order->status == 9 ? 'selected' : '' }}>キャンセル</option>
				</select>
			</div>
			<!-- <div class="lma-btn_box btn_min">
				<button type="button">更新</button>
			</div> -->
		</div>
	</div>
	<div class="lma-btn_box">
		<a href="{{ route('admin.orders.index') }}" class="bl">前に戻る</a>
	</div>
</section>
<script>
	document.addEventListener('DOMContentLoaded', function() {
		const copyBtn = document.getElementById('copy-btn');
		if (copyBtn) {
			copyBtn.addEventListener('click', function() {
				const text = document.getElementById('order-copy-text').innerText;
				navigator.clipboard.writeText(text).then(() => {
					copyBtn.textContent = 'コピーしました';
					setTimeout(() => { copyBtn.textContent = 'テキストをコピー'; }, 2000);
				});
			});
		}

		const taxIncludedPrice = {{ (int) round(($order->total_price ?? 0) * 1.1) }};
		const shippingFeeInput = document.getElementById('shipping-fee-input');
		if (shippingFeeInput) {
			shippingFeeInput.addEventListener('input', function() {
				const fee = parseInt(this.value) || 0;
				const grandTotal = taxIncludedPrice + fee;
				document.getElementById('grand-total-cell').textContent = grandTotal.toLocaleString() + '円';
			});
		}

		const shippingFeeSaveBtn = document.getElementById('shipping-fee-save');
		if (shippingFeeSaveBtn) {
			shippingFeeSaveBtn.addEventListener('click', function() {
				const orderId = {{ $order->id }};
				const shippingFee = document.getElementById('shipping-fee-input').value;
				fetch(`${BASE_URL}/admin/orders/${orderId}/shipping-fee`, {
						method: 'PUT',
						headers: {
							'Content-Type': 'application/json',
							'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
						},
						body: JSON.stringify({ shipping_fee: shippingFee })
					})
					.then(response => response.json())
					.then(data => {
						if (data.success) {
							alert('送料を更新しました');
						} else {
							alert('更新に失敗しました');
						}
					})
					.catch(error => {
						console.error('Error:', error);
						alert('エラーが発生しました');
					});
			});
		}

		const shippedDateSaveBtn = document.getElementById('shipped-date-save');
		if (shippedDateSaveBtn) {
			shippedDateSaveBtn.addEventListener('click', function() {
				const shippedDate = document.getElementById('shipped-date-input').value;
				if (!shippedDate) {
					alert('発送日を入力してください');
					return;
				}
				const [y, m] = shippedDate.split('-');
				if (!confirm('発送日を ' + shippedDate + ' に変更しますか？\nこの注文は ' + y + '年' + parseInt(m) + '月分の請求になります。')) {
					return;
				}
				fetch(`${BASE_URL}/admin/orders/{{ $order->id }}/shipped-at`, {
						method: 'PUT',
						headers: {
							'Content-Type': 'application/json',
							'Accept': 'application/json',
							'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
						},
						body: JSON.stringify({ shipped_date: shippedDate })
					})
					.then(response => response.json())
					.then(data => {
						if (data.success) {
							alert('発送日を変更しました');
							location.reload();
						} else {
							alert(data.message || '変更に失敗しました');
						}
					})
					.catch(error => {
						console.error('Error:', error);
						alert('エラーが発生しました');
					});
			});
		}

		const orderConfirmBtn = document.getElementById('order-confirm');
		if (orderConfirmBtn) {
			orderConfirmBtn.addEventListener('click', function() {
				const orderId = {{ $order->id }};
				const shippingFee = document.getElementById('shipping-fee-input').value;
				if (!confirm('送料 ' + (parseInt(shippingFee) || 0).toLocaleString() + '円で確定し、発送待ちにしますか？')) {
					return;
				}
				fetch(`${BASE_URL}/admin/orders/${orderId}/confirm`, {
						method: 'PUT',
						headers: {
							'Content-Type': 'application/json',
							'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
						},
						body: JSON.stringify({ shipping_fee: shippingFee })
					})
					.then(response => response.json())
					.then(data => {
						if (data.success) {
							alert('確定して発送待ちにしました');
							location.reload();
						} else {
							alert(data.message || '確定に失敗しました');
						}
					})
					.catch(error => {
						console.error('Error:', error);
						alert('エラーが発生しました');
					});
			});
		}

		const statusDropdowns = document.querySelectorAll('.status-dropdown');

		statusDropdowns.forEach(dropdown => {
			dropdown.addEventListener('change', function() {
				const orderId = this.dataset.orderId;
				const status = this.value;
				fetch(`${BASE_URL}/admin/orders/${orderId}/status`, {
						method: 'PUT',
						headers: {
							'Content-Type': 'application/json',
							'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
						},
						body: JSON.stringify({
							status: status
						})
					})
					.then(response => response.json())
					.then(data => {
						if (data.success) {
							alert('ステータスが更新されました');
						} else {
							alert('更新に失敗しました');
						}
					})
					.catch(error => {
						console.error('Error:', error);
						alert('エラーが発生しました');
					});
			});
		});
	});
</script>

<style>
	.log_list {
		margin: 20px 0;
		padding: 15px;
		background: #f8f9fa;
		border-radius: 5px;
	}

	.log_list h3 {
		margin: 0 0 15px 0;
		color: #333;
		font-size: 16px;
		font-weight: bold;
	}

	.log-items {
		max-height: 400px;
		overflow-y: auto;
	}

	.log-item {
		background: white;
		border: 1px solid #ddd;
		border-radius: 3px;
		margin-bottom: 10px;
		padding: 10px;
	}

	.log-header {
		display: flex;
		flex-wrap: wrap;
		gap: 10px;
		margin-bottom: 8px;
		font-size: 12px;
	}

	.log-date {
		color: #666;
		font-weight: bold;
	}

	.log-action {
		color: #007bff;
		font-weight: bold;
	}

	.log-user {
		color: #28a745;
	}

	.log-content {
		font-size: 13px;
	}

	.status-change {
		display: flex;
		align-items: center;
		gap: 5px;
		margin-bottom: 5px;
	}

	.status-old {
		color: #dc3545;
		font-weight: bold;
	}

	.status-arrow {
		color: #666;
	}

	.status-new {
		color: #28a745;
		font-weight: bold;
	}

	.log-description {
		color: #666;
		font-style: italic;
	}

	.no-logs {
		text-align: center;
		color: #666;
		font-style: italic;
		padding: 20px;
	}
</style>
@endsection