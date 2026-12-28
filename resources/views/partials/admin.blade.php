{{-- Admin dashboard: sales, top restaurants and the team (restaurant owners and couriers). --}}
<template x-if="route.name === 'admin' && user && isAdmin">
    <div>
        <div class="dash-head">
            <h1 class="display h-page">Dashboard</h1>
            <div class="range" role="group" aria-label="Time range">
                <button type="button" class="btn btn-small" x-bind:class="admin.days === 7 ? 'btn-dark' : 'btn-ghost'" x-on:click="setAdminDays(7)">7 days</button>
                <button type="button" class="btn btn-small" x-bind:class="admin.days === 30 ? 'btn-dark' : 'btn-ghost'" x-on:click="setAdminDays(30)">30 days</button>
                <button type="button" class="btn btn-small btn-ghost" x-on:click="downloadOrdersCsv()">Export orders</button>
            </div>
        </div>

        <template x-if="!admin.loading && pendingCount > 0">
            <section class="apps" aria-label="Applications waiting for review">
                <h2 class="h-section">Applications to review <span class="tab__n" x-text="pendingCount"></span></h2>
                <ul class="lines">
                    <template x-for="r in admin.applications.restaurants" x-bind:key="'r' + r.id">
                        <li class="apps__row">
                            <span>
                                <strong x-text="r.name"></strong> <span class="lines__sub" x-text="r.cuisine"></span><br>
                                <span class="lines__sub" x-text="r.address"></span><br>
                                <span class="lines__sub" x-text="'Owner: ' + (r.owner ? r.owner.name + ', ' + r.owner.email + ', ' + r.owner.phone : 'unknown')"></span>
                            </span>
                            <span class="apps__btns">
                                <button type="button" class="btn btn-primary btn-small" x-bind:disabled="admin.deciding" x-on:click="decideApplication('restaurants', r.id, true)">Approve</button>
                                <button type="button" class="btn btn-ghost btn-small" x-bind:disabled="admin.deciding" x-on:click="decideApplication('restaurants', r.id, false)">Reject</button>
                            </span>
                        </li>
                    </template>
                    <template x-for="c in admin.applications.couriers" x-bind:key="'c' + c.id">
                        <li class="apps__row">
                            <span>
                                <strong x-text="c.name"></strong> <span class="lines__sub" x-text="'Delivery partner, ' + c.vehicle"></span><br>
                                <span class="lines__sub" x-text="c.email + ', ' + c.phone"></span>
                            </span>
                            <span class="apps__btns">
                                <button type="button" class="btn btn-primary btn-small" x-bind:disabled="admin.deciding" x-on:click="decideApplication('couriers', c.id, true)">Approve</button>
                                <button type="button" class="btn btn-ghost btn-small" x-bind:disabled="admin.deciding" x-on:click="decideApplication('couriers', c.id, false)">Reject</button>
                            </span>
                        </li>
                    </template>
                </ul>
            </section>
        </template>

        <template x-if="admin.loading || !admin.summary"><div><div class="skeleton"></div><div class="skeleton"></div></div></template>

        <template x-if="!admin.loading && admin.summary">
            <div>
                <div class="kpis">
                    <div class="kpi"><div class="kpi__v" x-text="admin.summary.orders"></div><div class="kpi__l">Orders</div></div>
                    <div class="kpi"><div class="kpi__v" x-text="money(admin.summary.revenue_paise)"></div><div class="kpi__l">Revenue</div></div>
                    <div class="kpi"><div class="kpi__v" x-text="money(Math.round(admin.summary.avg_order_paise))"></div><div class="kpi__l">Average order</div></div>
                    <div class="kpi"><div class="kpi__v" x-text="((Number(admin.summary.cancellation_rate) || 0) * 100).toFixed(1) + '%'"></div><div class="kpi__l">Cancelled</div></div>
                </div>

                <h2 class="h-section">Revenue by day</h2>
                <template x-if="admin.daily.length === 0">
                    <p class="muted">No orders in this period yet. Revenue appears here once customers order.</p>
                </template>
                <template x-if="admin.daily.length > 0">
                    <div>
                        <div class="bars" role="img" x-bind:aria-label="'Revenue for ' + admin.daily.length + ' days'">
                            <template x-for="row in admin.daily" x-bind:key="row.date">
                                <div class="bars__col" x-bind:title="row.date + ': ' + money(row.revenue_paise) + ' from ' + row.orders + ' orders'">
                                    <div class="bars__bar" x-bind:style="'height:' + barHeight(row) + '%'"></div>
                                </div>
                            </template>
                        </div>
                        <div class="bars__axis"><span x-text="admin.daily[0].date"></span><span x-text="admin.daily[admin.daily.length - 1].date"></span></div>
                    </div>
                </template>

                <div class="grid-two">
                    <section>
                        <h2 class="h-section">Top restaurants</h2>
                        <template x-if="!admin.summary.top_restaurants || admin.summary.top_restaurants.length === 0"><p class="muted">No sales yet.</p></template>
                        <ul class="lines">
                            <template x-for="r in (admin.summary.top_restaurants || [])" x-bind:key="r.id">
                                <li><span><strong x-text="r.name"></strong> <span class="lines__sub" x-text="r.orders + ' orders'"></span></span><span class="num" x-text="money(r.revenue_paise)"></span></li>
                            </template>
                        </ul>
                    </section>
                    <section>
                        <h2 class="h-section">Orders by status</h2>
                        <ul class="lines">
                            <template x-for="b in (admin.summary.status_breakdown || [])" x-bind:key="b.status">
                                <li><span x-text="statusLabel(b.status)"></span><span class="num" x-text="b.count"></span></li>
                            </template>
                        </ul>
                    </section>
                </div>

                <div class="grid-two">
                    <section>
                        <h2 class="h-section">Restaurants</h2>
                        <ul class="lines">
                            <template x-for="r in admin.staff.restaurants" x-bind:key="r.id">
                                <li>
                                    <span><strong x-text="r.name"></strong><br><span class="lines__sub" x-text="r.owner ? r.owner.email : 'No owner'"></span></span>
                                    <span class="pill" x-bind:class="(r.approval_status || 'approved') !== 'approved' ? '' : (r.is_open ? 'pill--good' : 'pill--bad')" x-text="(r.approval_status || 'approved') === 'pending' ? 'Pending' : ((r.approval_status || 'approved') === 'rejected' ? 'Rejected' : (r.is_open ? 'Open' : 'Closed'))"></span>
                                </li>
                            </template>
                        </ul>
                    </section>
                    <section>
                        <h2 class="h-section">Delivery partners</h2>
                        <template x-if="admin.staff.couriers.length === 0"><p class="muted">No delivery partners yet.</p></template>
                        <ul class="lines">
                            <template x-for="c in admin.staff.couriers" x-bind:key="c.id">
                                <li>
                                    <span><strong x-text="c.name"></strong><br><span class="lines__sub" x-text="c.email"></span></span>
                                    <span class="pill" x-bind:class="(c.approval_status || 'approved') !== 'approved' ? '' : (c.is_active ? 'pill--good' : 'pill--bad')" x-text="(c.approval_status || 'approved') === 'pending' ? 'Pending' : ((c.approval_status || 'approved') === 'rejected' ? 'Rejected' : (c.is_active ? 'Active' : 'Disabled'))"></span>
                                </li>
                            </template>
                        </ul>
                    </section>
                </div>
            </div>
        </template>
    </div>
</template>
