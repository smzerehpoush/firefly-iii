<div class="hd-summary" x-data="boxes" id="box_out_holder">
    <section class="hd-wealth" aria-labelledby="hd-net-worth">
        <div class="hd-wealth-main">
            <h2 id="hd-net-worth">خالص دارایی</h2>
            <div class="hd-hero-amount" aria-live="polite" dir="rtl">
                <span x-show="netBox.net.length === 0">—</span>
                <template x-for="amount in netBox.net"><bdi x-text="amount"></bdi></template>
            </div>
            <a class="hd-wealth-link" href="{{ route('reports.report.default', ['allAssetAccounts', 'currentYearStart', 'currentYearEnd']) }}">گزارش دارایی <i class="bi bi-arrow-left" aria-hidden="true"></i></a>
        </div>
        <span class="hd-wealth-mark" aria-hidden="true"><i class="bi bi-graph-up"></i></span>
    </section>
    <div class="hd-summary-metrics" aria-label="خلاصهٔ دورهٔ انتخابی">
        <section class="hd-metric">
            <a href="{{ route('reports.report.default', ['allAssetAccounts', $start->format('Ymd'), $end->format('Ymd')]) }}" class="hd-metric-label"><span class="hd-metric-icon hd-metric-icon-blue"><i class="bi bi-arrow-down-up"></i></span> خالص گردش دوره</a>
            <strong><span x-show="balanceBox.amounts.length === 0">—</span><template x-for="amount in balanceBox.amounts"><bdi x-text="amount"></bdi></template></strong>
        </section>
        <section class="hd-metric">
            <a href="{{ route('budgets.index') }}" class="hd-metric-label"><span class="hd-metric-icon hd-metric-icon-mint"><i class="bi bi-pie-chart"></i></span> باقیماندهٔ بودجه</a>
            <strong><span x-show="leftBox.left.length === 0">—</span><template x-for="amount in leftBox.left"><bdi x-text="amount"></bdi></template></strong>
        </section>
        <section class="hd-metric">
            <a href="{{ route('subscriptions.index') }}" class="hd-metric-label"><span class="hd-metric-icon hd-metric-icon-amber"><i class="bi bi-calendar-check"></i></span> پرداخت‌های پیش رو</a>
            <strong><span x-show="billBox.unpaid.length === 0">—</span><template x-for="amount in billBox.unpaid"><bdi x-text="amount"></bdi></template></strong>
        </section>
    </div>
</div>
