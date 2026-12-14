<details class="card card--plain edit-order">
  <summary><h2 style="display:inline">عدّل بيانات الطلب</h2></summary>
  <form method="post" action="{{ url('/admin/orders/'.$order->id) }}" data-ajax class="stack" style="margin-top:14px">
    @csrf @method('PATCH')
    <div class="row row--2">
      <div class="field"><label for="e-name">اسم العميل</label><input type="text" id="e-name" name="customer_name" value="{{ $order->customer_name }}" maxlength="80" required></div>
      <div class="field"><label for="e-phone">التليفون</label><input type="tel" id="e-phone" name="phone" value="{{ $order->phone }}" dir="ltr" inputmode="tel" maxlength="30" required></div>
    </div>
    <div class="field"><label for="e-email">الإيميل (اختياري)</label><input type="email" id="e-email" name="email" value="{{ $order->email }}" dir="ltr" inputmode="email" maxlength="190"></div>
    <div class="row row--2">
      <div class="field"><label for="e-gov">المحافظة</label><input type="text" id="e-gov" name="governorate" value="{{ $order->governorate }}" maxlength="60" required></div>
      <div class="field"><label for="e-due">تاريخ التسليم</label><input type="date" id="e-due" name="due_date" value="{{ $order->due_date->toDateString() }}" required></div>
    </div>
    <div class="field"><label for="e-addr">العنوان</label><textarea id="e-addr" name="address" maxlength="500">{{ $order->address }}</textarea></div>
    <div class="row row--3">
      <div class="field"><label for="e-ship">الشحن (جنيه)</label><input type="number" id="e-ship" name="shipping_fee" value="{{ $order->shipping_fee }}" min="0" max="1000000" step="1" inputmode="numeric" required></div>
      <div class="field"><label for="e-disc">الخصم (جنيه)</label><input type="number" id="e-disc" name="discount" value="{{ $order->discount }}" min="0" max="1000000" step="1" inputmode="numeric" required></div>
      <div class="field"><label for="e-dep">العربون المطلوب</label><input type="number" id="e-dep" name="deposit_due" value="{{ $order->deposit_due }}" min="0" max="1000000" step="1" inputmode="numeric" required></div>
    </div>
    <div class="field"><label for="e-notes">ملاحظات</label><textarea id="e-notes" name="notes" maxlength="1000">{{ $order->notes }}</textarea></div>
    <input type="hidden" name="rush" value="0">
    <label class="check"><input type="checkbox" name="rush" value="1" @checked($order->rush)> طلب مستعجل</label>
    <button type="submit" class="btn btn--primary btn--block">احفظ التعديلات</button>
  </form>
</details>
