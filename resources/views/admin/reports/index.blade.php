@extends('layouts.admin')

@section('title', 'Revenue reports')
@section('heading', 'Revenue reports')

@section('content')
    <p class="page-description">Platform revenue only. Farmer-buyer crop-sale amounts and driver payments are not platform income.</p>

    <form class="filters" method="get" action="{{ route('admin.reports.revenue') }}">
        <div class="field">
            <label for="start_date">From</label>
            <input id="start_date" name="start_date" type="date" value="{{ $startDate }}" required>
        </div>
        <div class="field">
            <label for="end_date">To</label>
            <input id="end_date" name="end_date" type="date" value="{{ $endDate }}" required>
        </div>
        <div class="field">
            <label for="period">Group by</label>
            <select id="period" name="period">
                <option value="daily" @selected($period === 'daily')>Daily</option>
                <option value="weekly" @selected($period === 'weekly')>Weekly</option>
                <option value="monthly" @selected($period === 'monthly')>Monthly</option>
                <option value="yearly" @selected($period === 'yearly')>Yearly</option>
            </select>
        </div>
        <button class="button" type="submit">Show report</button>
    </form>

    <section class="stat-grid" aria-label="Revenue totals for selected date range">
        <article class="stat-card">
            <div class="stat-top"><span>Commission generated</span><span class="stat-icon">₹</span></div>
            <strong class="stat-value">₹{{ number_format((float) $totals['commission_generated'], 2) }}</strong>
            <div class="stat-foot">Based on commission calculation date</div>
        </article>
        <article class="stat-card">
            <div class="stat-top"><span>Commission collected</span><span class="stat-icon">₹</span></div>
            <strong class="stat-value">₹{{ number_format((float) $totals['commission_collected'], 2) }}</strong>
            <div class="stat-foot">Only admin-verified bank credits</div>
        </article>
        <article class="stat-card">
            <div class="stat-top"><span>Commission refunds</span><span class="stat-icon">↩</span></div>
            <strong class="stat-value">₹{{ number_format((float) $totals['refunds'], 2) }}</strong>
            <div class="stat-foot">Recorded actual bank debits</div>
        </article>
        <article class="stat-card">
            <div class="stat-top"><span>Net commission collected</span><span class="stat-icon">₹</span></div>
            <strong class="stat-value">₹{{ number_format((float) $totals['net_commission_collected'], 2) }}</strong>
            <div class="stat-foot">Commission credits less refunds in this period</div>
        </article>
        <article class="stat-card">
            <div class="stat-top"><span>Subscription revenue</span><span class="stat-icon">★</span></div>
            <strong class="stat-value">₹{{ number_format((float) $totals['subscription_revenue'], 2) }}</strong>
            <div class="stat-foot">Only admin-verified subscription payments</div>
        </article>
        <article class="stat-card">
            <div class="stat-top"><span>Net platform collections</span><span class="stat-icon">₹</span></div>
            <strong class="stat-value">₹{{ number_format((float) $totals['total_platform_net'], 2) }}</strong>
            <div class="stat-foot">Net commission plus subscription revenue</div>
        </article>
        <article class="stat-card">
            <div class="stat-top"><span>Unpaid commission</span><span class="stat-icon">◷</span></div>
            <strong class="stat-value">₹{{ number_format((float) $totals['commission_pending'], 2) }}</strong>
            <div class="stat-foot">Still pending, based on deal calculation date</div>
        </article>
        <article class="stat-card">
            <div class="stat-top"><span>Awaiting payment verification</span><span class="stat-icon">◷</span></div>
            <strong class="stat-value">₹{{ number_format((float) $totals['pending_verification'], 2) }}</strong>
            <div class="stat-foot">Currently pending proofs submitted in this period</div>
        </article>
    </section>

    <section class="panel-card">
        <div class="panel-head">
            <div><h2>{{ ucfirst($period) }} breakdown</h2><p>{{ \Carbon\CarbonImmutable::parse($startDate)->format('d M Y') }} – {{ \Carbon\CarbonImmutable::parse($endDate)->format('d M Y') }}</p></div>
        </div>
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Period</th>
                        <th>Generated</th>
                        <th>Collected</th>
                        <th>Refunds</th>
                        <th>Net commission</th>
                        <th>Subscriptions</th>
                        <th>Net platform</th>
                        <th>Pending commission</th>
                        <th>Pending verification</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($series as $row)
                        <tr>
                            <td><span class="primary-cell">{{ $row['label'] }}</span></td>
                            <td>₹{{ number_format((float) $row['commission_generated'], 2) }}</td>
                            <td>₹{{ number_format((float) $row['commission_collected'], 2) }}</td>
                            <td>₹{{ number_format((float) $row['refunds'], 2) }}</td>
                            <td>₹{{ number_format((float) $row['net_commission_collected'], 2) }}</td>
                            <td>₹{{ number_format((float) $row['subscription_revenue'], 2) }}</td>
                            <td class="money">₹{{ number_format((float) $row['total_platform_net'], 2) }}</td>
                            <td>₹{{ number_format((float) $row['commission_pending'], 2) }}</td>
                            <td>₹{{ number_format((float) $row['pending_verification'], 2) }}</td>
                        </tr>
                    @endforeach
                    <tr>
                        <td><strong>Total</strong></td>
                        <td><strong>₹{{ number_format((float) $totals['commission_generated'], 2) }}</strong></td>
                        <td><strong>₹{{ number_format((float) $totals['commission_collected'], 2) }}</strong></td>
                        <td><strong>₹{{ number_format((float) $totals['refunds'], 2) }}</strong></td>
                        <td><strong>₹{{ number_format((float) $totals['net_commission_collected'], 2) }}</strong></td>
                        <td><strong>₹{{ number_format((float) $totals['subscription_revenue'], 2) }}</strong></td>
                        <td class="money"><strong>₹{{ number_format((float) $totals['total_platform_net'], 2) }}</strong></td>
                        <td><strong>₹{{ number_format((float) $totals['commission_pending'], 2) }}</strong></td>
                        <td><strong>₹{{ number_format((float) $totals['pending_verification'], 2) }}</strong></td>
                    </tr>
                </tbody>
            </table>
        </div>
        <p class="footnote">Generated commission is grouped by calculation date; collections by admin verification date; refunds by recorded bank-debit date. Crop-sale proceeds are not collected by the platform.</p>
    </section>
@endsection
