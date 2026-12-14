<table class="foot" width="100%"><tr>
  <td style="text-align: right; width: 40%;">{{ $brand->name }} · <span dir="ltr">{{ $brand->site }}</span></td>
  <td style="text-align: center; width: 20%;">{{ $brand->label('page') }} {PAGENO} {{ $brand->label('of') }} {nbpg}</td>
  <td style="text-align: left; width: 40%;">{{ $brand->label('made_at') }} {{ now(\App\Reports\Kit\Brand::TZ)->format('Y/m/d H:i') }}</td>
</tr></table>
