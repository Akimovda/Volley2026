{{-- Подростки на взрослом мероприятии: по одобрению организатора / строго 18+. Виден только при age_policy=adult.
     Параметр: $minorsPolicy ('approval'|'strict'). --}}
@php $__mp = in_array($minorsPolicy ?? 'approval', ['approval', 'strict'], true) ? $minorsPolicy : 'approval'; @endphp
<div class="card mt-1 vp-minors-policy" style="overflow:visible;height:auto;min-height:0;margin-bottom:0">
    <label>{{ __('levelscheme.minors_policy_label') }}</label>
    <label class="radio-item">
        <input type="radio" name="minors_policy" value="approval" @checked($__mp === 'approval')>
        <div class="custom-radio"></div>
        <span>{{ __('levelscheme.minors_policy_approval') }}</span>
    </label>
    <label class="radio-item">
        <input type="radio" name="minors_policy" value="strict" @checked($__mp === 'strict')>
        <div class="custom-radio"></div>
        <span>{{ __('levelscheme.minors_policy_strict') }}</span>
    </label>
</div>
@once
<script>
(function () {
    function sync() {
        var c = document.querySelector('input[name="age_policy"]:checked');
        document.querySelectorAll('.vp-minors-policy').forEach(function (b) {
            b.classList.toggle('hidden', !(c && c.value === 'adult'));
        });
    }
    document.querySelectorAll('input[name="age_policy"]').forEach(function (r) { r.addEventListener('change', sync); });
    sync();
})();
</script>
@endonce
