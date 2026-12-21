<template>
  <Layout title="Home">
    <div class="dash">

      
  <!-- DASHBOARD HEADER -->
  <section class="banner" aria-label="Dashboard overview">
    <h1 class="banner-title">Dashboard overview</h1>
    <p class="banner-sub">Your business performance at a glance.</p>
  </section>


      <!-- NOTICES (load errors only) -->
      <div v-if="loadError" class="notices">
        <div class="notice notice--error" role="alert">
          <i class="fa-solid fa-triangle-exclamation"></i>
          <span>{{ loadError }}</span>
          <button type="button" class="notice-btn" @click="loadDashboard()">Try again</button>
        </div>
      </div>

      <!-- SKELETON -->
      <div v-if="firstLoad" class="dash-body" aria-busy="true" aria-label="Loading dashboard">
        <div class="kpi-row">
          <div v-for="n in 4" :key="n" class="card sk-card"><div class="sk sk-line"></div><div class="sk sk-big"></div></div>
        </div>
        <div class="row-main">
          <div class="card sk-card"><div class="sk sk-line"></div><div class="sk sk-block sk-tall"></div></div>
          <div class="card sk-card"><div class="sk sk-line"></div><div class="sk sk-block sk-tall"></div></div>
        </div>
      </div>

      <div v-else class="dash-body" :class="{ 'is-loading': loading }" :aria-busy="loading">

        <!-- KPI CARDS -->
        <div class="kpi-row">
          <article v-for="k in kpis" :key="k.key" class="card kpi" :class="`kpi--${k.tone}`" tabindex="0" v-bind="tipBind(() => kpiTip(k))">
            <span class="kpi-ico"><i :class="k.icon"></i></span>
            <div class="kpi-main">
              <p class="kpi-label">{{ k.label }}</p>
              <p class="kpi-value">{{ kpiValue(k) }}</p>
              <p class="kpi-foot">
                <template v-if="k.trend && k.trend.available">
                  <span class="kpi-trend" :class="k.trend.direction"><i :class="trendIcon(k.trend)"></i>{{ k.trend.text }}</span>
                  <span>vs yesterday</span>
                </template>
                <span v-else>{{ k.sub }}</span>
              </p>
            </div>
            <svg v-if="k.spark" class="kpi-spark" viewBox="0 0 120 40" preserveAspectRatio="none" aria-hidden="true">
              <defs>
                <linearGradient :id="`hm-sp-${k.key}`" x1="0" y1="0" x2="0" y2="1">
                  <stop offset="0%" style="stop-color: var(--k); stop-opacity: .28" />
                  <stop offset="100%" style="stop-color: var(--k); stop-opacity: 0" />
                </linearGradient>
              </defs>
              <path class="spark-area" :class="{ 'is-on': barsReady }" :d="k.spark.area" :fill="`url(#hm-sp-${k.key})`" />
              <path class="spark-line" :class="{ 'is-on': barsReady }" :d="k.spark.line" pathLength="1" />
            </svg>
            <!-- No data yet: dotted flat line so the card never looks broken -->
            <svg v-else class="kpi-spark kpi-spark--empty" viewBox="0 0 120 40" preserveAspectRatio="none" aria-hidden="true">
              <line x1="2" y1="30" x2="118" y2="30" />
            </svg>
          </article>
        </div>

        <!-- SALES OVERVIEW + QUICK STATS -->
        <div class="row-main">

          <section class="card card--so" aria-labelledby="hm-so">
            <header class="card-header">
              <div class="card-head-l">
                <span class="card-icon"><i class="fa-solid fa-chart-column"></i></span>
                <div>
                  <h2 id="hm-so" class="card-title">Sales overview</h2>
                  <p class="card-sub">Your sales performance at a glance</p>
                </div>
              </div>
            </header>

            <div v-if="hasMix || chart.hasData" class="so-grid">
              <!-- donut -->
              <div class="so-pane so-pane--mix">
                <div class="pane-head">
                  <h3 class="pane-title">Top products</h3>
                  <div class="seg seg--sm" role="group" aria-label="Measure by">
                    <button type="button" class="seg-btn" :class="{ 'seg-btn--active': mixMetric === 'sales' }" :aria-pressed="mixMetric === 'sales'" @click="setMixMetric('sales')">Sales</button>
                    <button type="button" class="seg-btn" :class="{ 'seg-btn--active': mixMetric === 'profit' }" :aria-pressed="mixMetric === 'profit'" @click="setMixMetric('profit')">Profit</button>
                    <button type="button" class="seg-btn" :class="{ 'seg-btn--active': mixMetric === 'qty' }" :aria-pressed="mixMetric === 'qty'" @click="setMixMetric('qty')">Units</button>
                  </div>
                </div>

                <div v-if="hasMix" class="mix">
                  <div class="donut">
                    <svg viewBox="0 0 200 200" role="group" aria-label="Share of sales by product">
                      <circle class="donut-track" cx="100" cy="100" r="74" />
                      <circle
                        v-for="(a, i) in mixArcs" :key="'arc' + i"
                        class="donut-seg" :class="{ 'is-on': focusIdx === i, 'is-dim': focusIdx !== null && focusIdx !== i }"
                        cx="100" cy="100" r="74" transform="rotate(-90 100 100)"
                        :stroke="mixRows[i].color"
                        :stroke-dasharray="`${mixReady ? a.len : 0} ${a.C}`"
                        :stroke-dashoffset="a.offset"
                        tabindex="0" role="button"
                        :aria-label="`${mixRows[i].name}, ${mixRows[i].pct.toFixed(1)} percent`"
                        v-bind="tipBind(() => mixTip(mixRows[i]), { tap: false, pointer: true })"
                        @mouseenter="hoverIdx = i" @mouseleave="hoverIdx = null"
                        @focus="hoverIdx = i" @blur="hoverIdx = null"
                        @click="pickMix(i)" @keydown.enter.prevent="pickMix(i)" @keydown.space.prevent="pickMix(i)"
                      />
                    </svg>
                    <div class="donut-center" aria-live="polite">
                      <template v-if="focusRow">
                        <strong>{{ focusRow.pct.toFixed(1) }}%</strong>
                        <span class="dc-name">{{ focusRow.name }}</span>
                        <span class="dc-sub">{{ mixValueText(focusRow) }}</span>
                      </template>
                      <template v-else>
                        <strong>{{ mixMetric === 'qty' ? formatNumber(mixTotal) : '₱' + compact(mixTotal) }}</strong>
                        <span class="dc-name">{{ mixTotalLabel }}</span>
                      </template>
                    </div>
                  </div>

                  <ul class="mix-list">
                    <li v-for="(r, i) in mixRows" :key="r.name + i" :class="{ 'mix-item--sel': mixIdx === i }">
                      <button type="button" class="mix-row" :class="{ 'mix-row--on': focusIdx === i && mixIdx !== i }" :aria-pressed="mixIdx === i" v-bind="tipBind(() => mixTip(r), { tap: false })" @click="pickMix(i)" @mouseenter="hoverIdx = i" @mouseleave="hoverIdx = null" @focus="hoverIdx = i" @blur="hoverIdx = null">
                        <i class="mix-dot" :style="{ background: r.color }"></i>
                        <span class="mix-name">{{ r.name }}</span>
                        <span class="mix-amt">{{ mixValueText(r) }}</span>
                        <span class="mix-pct">{{ r.pct.toFixed(1) }}%</span>
                      </button>
                      <dl v-if="mixIdx === i" class="mix-detail">
                        <div><dt>Sales</dt><dd>₱{{ price(r.sales) }}</dd></div>
                        <div v-if="r.profit !== null"><dt>Profit</dt><dd>₱{{ price(r.profit) }}</dd></div>
                        <template v-if="r.qty !== null">
                          <div><dt>Margin</dt><dd>{{ r.sales ? ((r.profit / r.sales) * 100).toFixed(1) : '0.0' }}%</dd></div>
                          <div><dt>Units sold</dt><dd>{{ formatNumber(r.qty) }}</dd></div>
                          <div><dt>Average price</dt><dd>₱{{ price(r.qty ? r.sales / r.qty : 0) }}</dd></div>
                        </template>
                        <div v-else><dt>Includes</dt><dd>All other products</dd></div>
                      </dl>
                    </li>
                  </ul>
                </div>
                <!-- No data for this measure: ghost ring + message -->
                <div v-else class="mix-empty">
                  <div class="donut donut--ghost">
                    <svg viewBox="0 0 200 200" aria-hidden="true">
                      <circle class="donut-track donut-track--ghost" cx="100" cy="100" r="74" />
                    </svg>
                    <div class="donut-center">
                      <strong>{{ mixMetric === 'qty' ? '0' : '₱0' }}</strong>
                      <span class="dc-name">{{ mixTotalLabel }}</span>
                    </div>
                  </div>
                  <p class="empty-title">{{ mixEmptyTitle }}</p>
                  <p class="empty-sub">Product shares appear after your first sale.</p>
                </div>
              </div>

              <!-- bars -->
              <div class="so-pane so-pane--chart">
                <div class="pane-head">
                  <h3 class="pane-title">Daily sales</h3>
                  <div class="seg seg--sm" role="group" aria-label="Chart range">
                    <button type="button" class="seg-btn" :class="{ 'seg-btn--active': chartRange === 'week' }" :aria-pressed="chartRange === 'week'" @click="setChartRange('week')">7 days</button>
                    <button type="button" class="seg-btn" :class="{ 'seg-btn--active': chartRange === 'month' }" :aria-pressed="chartRange === 'month'" @click="setChartRange('month')">{{ monthName }}</button>
                  </div>
                </div>

                <div class="chart" role="group" aria-label="Sales per day">
                  <div class="chart-area">
                    <div v-for="t in chart.ticks" :key="t.pct" class="gl" :style="{ bottom: t.pct + '%' }"><span>{{ t.label }}</span></div>
                    <div class="bars">
                      <div v-for="b in chart.bars" :key="b.key" class="bar" tabindex="0" v-bind="tipBind(() => dayTip(b.key))">
                        <span class="bar-fill" :class="{ 'bar-fill--today': b.today, 'bar-fill--peak': b.peak, 'bar-fill--zero': b.v <= 0 }" :style="{ height: (barsReady ? b.pct : 0) + '%' }">
                          <span v-if="b.peak" class="bar-pill">₱{{ price(b.v) }}</span>
                        </span>
                      </div>
                    </div>
                    <!-- No sales in this range -->
                    <div v-if="!chart.hasData" class="chart-empty" role="status">
                      <i class="fa-solid fa-chart-column"></i>
                      <span>{{ chartEmptyText }}</span>
                    </div>
                  </div>
                  <div class="chart-x">
                    <span v-for="b in chart.bars" :key="b.key" :class="{ 'is-hidden': !b.showLabel, 'is-today': b.today }">{{ b.label }}</span>
                  </div>
                </div>
              </div>
            </div>

            <div v-else class="empty">
              <span class="empty-ico"><i class="fa-solid fa-chart-pie"></i></span>
              <p class="empty-title">No sales this month yet</p>
              <p class="empty-sub">Charts will appear after your first sale.</p>
            </div>

            <p v-if="hasMix || chart.hasData" class="so-insight">
              <i :class="insightIcon"></i>
              <span>{{ insightText }}</span>
            </p>
            <footer v-if="canReports && hasMix" class="so-foot">
              <router-link :to="{ name: 'reports' }" class="link-btn">See the full ranking in Reports<i class="fa-solid fa-arrow-right"></i></router-link>
            </footer>
          </section>

          <section class="card card--qs" aria-labelledby="hm-stock">
            <header class="card-header">
              <div class="card-head-l">
                <span class="card-icon card-icon--amber"><i class="fa-solid fa-bolt"></i></span>
                <div>
                  <h2 id="hm-stock" class="card-title">Quick stats</h2>
                  <p class="card-sub">Stock on the shelf right now</p>
                </div>
              </div>
            </header>

            <!-- Rows are links only for roles that can open the Product List -->
            <div class="qs-list">
              <component :is="canProducts ? 'router-link' : 'div'" v-for="q in quickStats" :key="q.key" v-bind="tileProps(q.query, () => qsTip(q))" class="qs" :class="[`qs--${q.tone}`, { 'qs--static': !canProducts }]">
                <span class="qs-ico"><i :class="q.icon"></i></span>
                <span class="qs-body">
                  <span class="qs-top"><span class="qs-label">{{ q.label }}</span><strong class="qs-value">{{ q.value }}</strong></span>
                  <span class="qs-track"><span class="qs-fill" :style="{ width: (barsReady ? q.pct : 0) + '%' }"></span></span>
                  <span class="qs-sub">{{ q.sub }}</span>
                </span>
              </component>
            </div>

            <!-- No products at all -->
            <p v-if="!stockCoverage" class="empty-note empty-note--qs" role="status">
              <i class="fa-solid fa-box-open"></i>
              <span>No products yet. Add a product to track stock here.</span>
            </p>

            <div v-if="canProducts || canInvLogs || canSuppliers" class="link-list">
              <router-link v-if="canProducts"  :to="{ name: 'products' }"><i class="fa-solid fa-boxes-stacked"></i>Manage products<i class="fa-solid fa-chevron-right"></i></router-link>
              <router-link v-if="canInvLogs"   :to="{ name: 'inventory-logs' }"><i class="fa-solid fa-clock-rotate-left"></i>Inventory logs<i class="fa-solid fa-chevron-right"></i></router-link>
              <router-link v-if="canSuppliers" :to="{ name: 'suppliers' }"><i class="fa-solid fa-truck"></i>Suppliers<i class="fa-solid fa-chevron-right"></i></router-link>
            </div>
          </section>
        </div>

        <!-- DAILY TARGET + MONTH PACE -->
        <div class="row-two">
          <section class="card" aria-labelledby="hm-today">
            <header class="card-header">
              <div class="card-head-l">
                <span class="card-icon"><i class="fa-solid fa-bullseye"></i></span>
                <div>
                  <h2 id="hm-today" class="card-title">Daily target</h2>
                  <p class="card-sub">How today compares with your goal</p>
                </div>
              </div>
              <div class="seg" role="group" aria-label="Daily target">
                <button v-for="t in targetModes" :key="t.key" type="button" class="seg-btn" :class="{ 'seg-btn--active': targetMode === t.key }" :aria-pressed="targetMode === t.key" @click="setTargetMode(t.key)">{{ t.label }}</button>
              </div>
            </header>

            <p class="big-value big-value--sm">₱{{ price(anim.today) }}</p>
            <p v-if="!num(todaySales)" class="empty-note" role="status">
              <i class="fa-solid fa-hourglass-half"></i>
              <span>No sales yet today. This updates with your first sale.</span>
            </p>
            <p v-if="todayTrend.available" class="trend-line">
              <span class="kpi-trend" :class="todayTrend.direction" tabindex="0" v-bind="tipBind(() => todayTrendTip())"><i :class="trendIcon(todayTrend)"></i>{{ todayTrend.text }}</span>
              <span>vs yesterday</span>
            </p>

            <div class="goal">
              <div class="goal-head">
                <span>{{ goalLabel }}</span>
                <label v-if="targetMode === 'custom'" class="goal-input">₱<input type="number" min="0" step="100" inputmode="decimal" v-model.number="customTarget" aria-label="Custom daily target" @change="saveTarget" /></label>
                <strong v-else-if="target > 0">₱{{ price(target) }}</strong>
              </div>
              <div class="goal-track" role="progressbar" tabindex="0" :aria-valuenow="Math.min(goalPct, 100)" aria-valuemin="0" aria-valuemax="100" v-bind="tipBind(() => goalTip())">
                <div class="goal-fill" :class="{ 'goal-fill--done': goalPct >= 100 }" :style="{ width: goalBarPct + '%' }"></div>
              </div>
              <p class="goal-sub">{{ goalText }}</p>
            </div>
          </section>

          <section class="card" aria-labelledby="hm-month">
            <header class="card-header">
              <div class="card-head-l">
                <span class="card-icon card-icon--violet"><i class="fa-solid fa-calendar-days"></i></span>
                <div>
                  <h2 id="hm-month" class="card-title">{{ monthName }} so far</h2>
                  <p class="card-sub">Day {{ dayOfMonth }} of {{ daysInMonth }}</p>
                </div>
              </div>
            </header>

            <p class="big-value big-value--sm">₱{{ price(anim.month) }}</p>
            <p v-if="!num(monthlyTotal)" class="empty-note" role="status">
              <i class="fa-solid fa-hourglass-half"></i>
              <span>No sales yet in {{ monthName }}.</span>
            </p>
            <p v-if="lastMonthTotal" class="trend-line">
              <span class="kpi-trend" :class="monthBeat ? 'up' : 'flat'" tabindex="0" v-bind="tipBind(() => monthTrendTip())"><i :class="monthBeat ? 'fa-solid fa-arrow-trend-up' : 'fa-solid fa-flag-checkered'"></i>{{ monthBeat ? 'Beat last month' : '₱' + price(monthGap) + ' to go' }}</span>
              <span>{{ monthBeat ? `last month in full was ₱${price(lastMonthTotal)}` : `to match last month in full (₱${price(lastMonthTotal)})` }}</span>
            </p>

            <div class="goal">
              <div class="goal-head"><span>Month progress</span><strong>{{ Math.round(monthProgress) }}%</strong></div>
              <div class="goal-track" role="progressbar" tabindex="0" :aria-valuenow="Math.round(monthProgress)" aria-valuemin="0" aria-valuemax="100" v-bind="tipBind(() => monthTip())">
                <div class="goal-fill goal-fill--blue" :style="{ width: monthBarPct + '%' }"></div>
              </div>
            </div>

            <dl class="mini-stats">
              <div class="ms" tabindex="0" v-bind="tipBind(() => statTip('profit'))"><dt><i class="fa-solid fa-arrow-trend-up"></i>Profit</dt><dd class="green">₱{{ price(anim.profit) }}</dd></div>
              <div class="ms" tabindex="0" v-bind="tipBind(() => statTip('margin'))"><dt><i class="fa-solid fa-percent"></i>Margin</dt><dd>{{ anim.margin.toFixed(1) }}%</dd></div>
              <div class="ms" tabindex="0" v-bind="tipBind(() => statTip('best'))">
                <dt><i class="fa-solid fa-trophy"></i>Best day</dt>
                <dd>{{ bestDay ? '₱' + price(bestDay.total) : '—' }}</dd>
                <span class="ms-sub">{{ bestDay ? bestDayLabel : 'No sales yet' }}</span>
              </div>
            </dl>
          </section>
        </div>

        <!-- BUSIEST DAYS HEATMAP -->
        <section class="card" aria-labelledby="hm-cal">
          <header class="card-header">
            <div class="card-head-l">
              <span class="card-icon card-icon--violet"><i class="fa-solid fa-table-cells"></i></span>
              <div>
                <h2 id="hm-cal" class="card-title">Busiest days in {{ monthName }}</h2>
                <p class="card-sub">Darker days had {{ calMetric === 'tx' ? 'more transactions' : 'higher sales' }}. Hover or tap a day for its numbers.</p>
              </div>
            </div>
            <div class="seg" role="group" aria-label="Calendar metric">
              <button type="button" class="seg-btn" :class="{ 'seg-btn--active': calMetric === 'total' }" :aria-pressed="calMetric === 'total'" @click="calMetric = 'total'">Sales</button>
              <button type="button" class="seg-btn" :class="{ 'seg-btn--active': calMetric === 'tx' }" :aria-pressed="calMetric === 'tx'" @click="calMetric = 'tx'">Transactions</button>
            </div>
          </header>

          <!-- Whole month is empty -->
          <p v-if="!hasAnySales" class="empty-note empty-note--block" role="status">
            <i class="fa-solid fa-table-cells"></i>
            <span>No sales recorded in {{ monthName }} yet. Days will shade in as sales come in.</span>
          </p>

          <div class="cal-layout">
            <div class="cal" :class="{ 'cal--tx': calMetric === 'tx' }">
              <span v-for="(w, i) in weekdays" :key="'w' + i" class="cal-dow">{{ w }}</span>
              <template v-for="(c, i) in calendar" :key="i">
                <span v-if="!c" class="cal-blank"></span>
                <button v-else type="button" class="cal-day" :style="{ '--i': i }" :class="[`lv${c.level}`, { 'cal-day--sel': c.key === activeRow.key, 'cal-day--today': c.key === todayKey, 'cal-day--peak': c.key === peakKey }]" :disabled="c.future" :aria-pressed="c.key === activeRow.key" :aria-label="`${c.d}: ${calValueText(c.v)}`" v-bind="tipBind(() => dayTip(c.key))" @click="selectDay(c.key)">{{ c.d }}</button>
              </template>
              <div class="cal-scale"><span>{{ calMetric === 'tx' ? 'Quieter' : 'Less' }}</span><i class="lv0"></i><i class="lv1"></i><i class="lv2"></i><i class="lv3"></i><i class="lv4"></i><span>{{ calMetric === 'tx' ? 'Busier' : 'More' }}</span></div>
            </div>

            <div class="day" aria-live="polite">
              <div class="day-head">
                <h3 class="day-title">{{ activeLabel }}</h3>
                <span v-if="activeIsToday" class="chip">Today</span>
                <span v-if="activeIsBusiest" class="chip chip--live">Busiest day</span>
                <button v-if="!activeIsToday" type="button" class="link-btn" @click="backToToday">Back to today</button>
              </div>
              <p class="day-value">{{ calMetric === 'tx' ? formatNumber(activeRow.tx) + (activeRow.tx === 1 ? ' transaction' : ' transactions') : '₱' + price(anim.day) }}</p>
              <div v-if="activeRow.total > 0" class="split-wrap">
                <div class="split-bar" role="img" :aria-label="`Profit ${activeMargin} percent of sales`">
                  <span class="split-seg split-seg--profit" tabindex="0" :style="{ width: (splitReady ? activeProfitPct : 0) + '%' }" v-bind="tipBind(() => splitTip('profit'))"></span>
                  <span class="split-seg split-seg--cost" tabindex="0" :style="{ width: (splitReady ? 100 - activeProfitPct : 0) + '%' }" v-bind="tipBind(() => splitTip('cost'))"></span>
                </div>
                <div class="split-legend"><span><i class="sl sl--profit"></i>Profit</span><span><i class="sl sl--cost"></i>Cost of goods</span></div>
              </div>
              <p v-else class="empty-note empty-note--day" role="status">
                <i class="fa-regular fa-calendar"></i>
                <span>{{ activeIsToday ? 'No sales yet today.' : 'No sales on this day.' }}</span>
              </p>
              <dl class="facts">
                <div><dt>Transactions</dt><dd>{{ formatNumber(activeRow.tx) }}</dd></div>
                <div><dt>Sales</dt><dd>₱{{ price(activeRow.total) }}</dd></div>
                <div><dt>Profit</dt><dd class="green">₱{{ price(activeRow.profit) }}</dd></div>
                <div><dt>Cost of goods</dt><dd>₱{{ price(activeCost) }}</dd></div>
                <div><dt>Margin</dt><dd>{{ activeMargin }}%</dd></div>
                <div><dt>Share of month {{ calMetric === 'tx' ? 'transactions' : 'sales' }}</dt><dd>{{ activeShare }}%</dd></div>
                <div><dt>Vs daily average</dt><dd :class="activeVsAvg >= 0 ? 'green' : 'red'">{{ activeVsAvg >= 0 ? '+' : '' }}{{ activeVsAvg.toFixed(1) }}%</dd></div>
              </dl>
            </div>
          </div>
        </section>

        <!-- ACTIVITY + CHEER + QUICK ACTIONS -->
        <div class="row-bottom">

          <section class="card" aria-labelledby="hm-act">
            <header class="card-header card-header--tight">
              <div class="card-head-l">
                <span class="card-icon card-icon--blue"><i class="fa-regular fa-clock"></i></span>
                <h2 id="hm-act" class="card-title">Recent activity</h2>
              </div>
              <router-link v-if="canInvLogs" :to="{ name: 'inventory-logs' }" class="link-btn">View all<i class="fa-solid fa-arrow-right"></i></router-link>
            </header>
            <ul v-if="recentActivity.length" class="act-list">
              <li v-for="n in recentActivity" :key="n.id">
                <!-- Rows open the Inventory logs (and highlight that entry) for roles that can see them -->
                <component :is="canInvLogs ? 'router-link' : 'div'" v-bind="actProps(n)" class="act" :class="[`act--${n.tone}`, { 'act--link': canInvLogs }]">
                  <span class="act-ico"><i :class="n.icon"></i></span>
                  <span class="act-body">
                    <span class="act-title">{{ n.title }}</span>
                    <span class="act-desc">{{ n.description }}</span>
                  </span>
                  <span class="act-time">{{ n.when }}</span>
                </component>
              </li>
            </ul>
            <div v-else class="empty empty--sm">
              <p class="empty-title">No activity yet</p>
              <p class="empty-sub">New sales and stock changes will appear here.</p>
            </div>
          </section>

          <section class="cheer" :class="`cheer--${cheer.tone}`" aria-label="Today's progress">
            <div class="cheer-copy">
              <span class="cheer-badge"><i :class="cheer.icon"></i></span>
              <h2 class="cheer-title">{{ cheer.title }}</h2>
              <p class="cheer-text">{{ cheer.text }}</p>
              <router-link v-if="cheer.to" :to="cheer.to" class="cheer-btn">{{ cheer.cta }}<i class="fa-solid fa-arrow-right"></i></router-link>
            </div>
          </section>

          <section class="card" aria-labelledby="hm-qa">
            <header class="card-header card-header--tight">
              <h2 id="hm-qa" class="card-title">Quick actions</h2>
            </header>
            <div class="qa-grid">
              <router-link v-for="a in quickActions" :key="a.label" :to="a.to" class="qa" :class="`qa--${a.tone}`">
                <span class="qa-ico"><i :class="a.icon"></i></span>
                <span class="qa-label">{{ a.label }}</span>
              </router-link>
            </div>
          </section>
        </div>

      </div>

      <!-- SHARED TOOLTIP -->
      <div
        class="tip"
        :class="{ 'tip--on': tip.show, 'tip--below': tip.below }"
        :style="{ left: tip.x + 'px', top: tip.y + 'px' }"
        role="tooltip"
        aria-hidden="true"
      >
        <p class="tip-title">
          <i v-if="tip.content.color" class="tip-dot" :style="{ background: tip.content.color }"></i>
          <span>{{ tip.content.title }}</span>
        </p>
        <dl v-if="tip.content.rows && tip.content.rows.length" class="tip-rows">
          <div v-for="(r, i) in tip.content.rows" :key="i" class="tip-row">
            <dt>{{ r.k }}</dt>
            <dd :class="r.tone ? 'tip-' + r.tone : ''">{{ r.v }}</dd>
          </div>
        </dl>
        <p v-if="tip.content.note" class="tip-note">{{ tip.content.note }}</p>
      </div>

    </div>
  </Layout>
</template>

<script>
import api from '@/api/axios'
import Layout from '@/components/Layout.vue'
import { useAuthStore } from '@/stores/auth'
import { useNotificationsStore } from '@/stores/notifications'
import { canAccess } from '@/utils/permissions'

// Protected route (auth:sanctum). See routes/api.php.
const DASHBOARD_URL = '/api/dashboard'
const TARGET_KEY = 'home.target'
const pad = (n) => String(n).padStart(2, '0')

// How many named products the donut shows. Everything else is one grey "Other items" slice.
const MIX_LIMIT = 3

// Same notification types as the bell menu in Layout.vue.
const ACTIVITY_META = {
  sale:              { icon: 'fa-solid fa-cart-shopping',        tone: 'green' },
  low_stock:         { icon: 'fa-solid fa-triangle-exclamation', tone: 'amber' },
  out_of_stock:      { icon: 'fa-solid fa-circle-xmark',         tone: 'red' },
  supplier_delivery: { icon: 'fa-solid fa-truck',                tone: 'blue' },
  product_created:   { icon: 'fa-solid fa-box-open',             tone: 'violet' },
}

const prefersReducedMotion = () =>
  typeof window !== 'undefined' && window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches

export default {
  name: 'HomeView',
  components: { Layout },

  data() {
    return {
      MIX_LIMIT,
      todaySales: 0,
      itemsSoldToday: 0,
      transactionsToday: 0,
      inventorySummary: {},
      monthlySales: [],
      dailyProfit: [],
      topSellingItems: [],
      totalProfit: 0,
      monthlyTotal: 0,
      yesterdayTotal: null,
      lastMonthTotal: null,

      targetModes: [
        { key: 'yesterday', label: 'Yesterday' },
        { key: 'average', label: 'Average' },
        { key: 'custom', label: 'Custom' },
      ],
      targetMode: 'yesterday',
      customTarget: 0,
      calMetric: 'total', // heatmap shading: 'total' (sales) | 'tx' (transactions)
      selectedKey: null,
      weekdays: ['S', 'M', 'T', 'W', 'T', 'F', 'S'],

      chartRange: 'week', // bar chart: 'week' (last 7 days) | 'month'
      mixMetric: 'sales', // donut measure: 'sales' | 'profit' | 'qty'
      mixIdx: null,
      hoverIdx: null,
      mixReady: false,

      // Entrance animation state: numbers count up and bars grow once data has loaded.
      anim: {
        today: 0, month: 0, tx: 0, items: 0, avg: 0, todayProfit: 0,
        profit: 0, margin: 0, inHand: 0, low: 0, out: 0, day: 0,
      },
      barsReady: false,
      splitReady: false,
      raf: 0,
      dayRaf: 0,

      // Shared tooltip state
      tip: { show: false, x: 0, y: 0, below: false, content: { title: '', rows: [], note: '', color: '' } },

      firstLoad: true,
      loading: false,
      loadError: '',
      requestSeq: 0,
    }
  },

  computed: {
    /* ── ROLE-BASED LINKS ────────────────────────────────── */
    user() { return useAuthStore().user || null },
    role() { return this.user?.role || '' },
    canReports()      { return canAccess(this.role, '/reports') },
    canProducts()     { return canAccess(this.role, '/products') },
    canTransactions() { return canAccess(this.role, '/sales-transaction') },
    canSuppliers()    { return canAccess(this.role, '/suppliers') },
    canInvLogs()      { return canAccess(this.role, '/inventory-logs') },
    canPos()          { return canAccess(this.role, '/point-of-sale') },

    todayKey() { return new Date().toLocaleDateString('en-CA') },
    yesterdayKey() { return new Date(Date.now() - 86400000).toLocaleDateString('en-CA') },
    monthName() { return new Date().toLocaleDateString('en-US', { month: 'long' }) },
    dayOfMonth() { return new Date().getDate() },
    daysInMonth() { const n = new Date(); return new Date(n.getFullYear(), n.getMonth() + 1, 0).getDate() },
    monthProgress() { return (this.dayOfMonth / this.daysInMonth) * 100 },
    bestDay() {
      const rows = this.monthRows.filter((r) => r.total > 0)
      return rows.length ? rows.reduce((a, r) => (r.total > a.total ? r : a)) : null
    },
    bestDayLabel() {
      const d = this.bestDay
      if (!d) return ''
      return d.key === this.todayKey
        ? 'Today'
        : new Date(d.key + 'T00:00:00').toLocaleDateString('en-US', { weekday: 'short', month: 'short', day: 'numeric' })
    },

    /* Month so far vs last month in full — plain numbers, no forecast. */
    monthGap() { return Math.max(this.num(this.lastMonthTotal) - this.num(this.monthlyTotal), 0) },
    monthBeat() { return this.num(this.lastMonthTotal) > 0 && this.num(this.monthlyTotal) >= this.num(this.lastMonthTotal) },

    /* LOW = above 0 but at/below reorder level. OUT = exactly 0. They never overlap. */
    lowStockCount() { return this.num(this.inventorySummary.low_stock_items) },
    outOfStockCount() { return this.num(this.inventorySummary.out_of_stock_items) },
    avgTodaySale() { return this.transactionsToday ? this.num(this.todaySales) / this.num(this.transactionsToday) : 0 },
    monthMarginPct() {
      const t = this.num(this.monthlyTotal)
      return t ? ((this.num(this.totalProfit) / t) * 100).toFixed(1) : '0.0'
    },
    todayTrend() { return this.makeTrend(this.todaySales, this.yesterdayTotal) },

    /* daily target */
    avgDaily() {
      const rows = this.monthRows.filter((r) => r.key !== this.todayKey && r.total > 0)
      return rows.length ? rows.reduce((a, r) => a + r.total, 0) / rows.length : 0
    },
    target() {
      if (this.targetMode === 'custom') return this.num(this.customTarget)
      if (this.targetMode === 'average') return this.avgDaily
      return this.num(this.yesterdayTotal)
    },
    goalPct() { return this.target ? Math.round((this.num(this.todaySales) / this.target) * 100) : 0 },
    goalBarPct() { return this.barsReady ? Math.min(this.goalPct, 100) : 0 },
    monthBarPct() { return this.barsReady ? this.monthProgress : 0 },
    goalLabel() {
      const base = { yesterday: 'Match yesterday', average: 'Match your daily average', custom: 'Daily target' }[this.targetMode]
      return this.goalPct >= 100 ? 'Target reached' : base
    },
    goalText() {
      if (!this.target) return this.targetMode === 'custom' ? 'Enter an amount to track your progress.' : 'Not enough earlier sales to set a target.'
      const diff = this.num(this.todaySales) - this.target
      return diff >= 0 ? `₱${this.price(diff)} past the target (${this.goalPct}%)` : `₱${this.price(-diff)} to go (${this.goalPct}%)`
    },

    todaysProfit() {
      const row = this.dailyProfit.find((p) => String(p.date || '').slice(0, 10) === this.todayKey)
      return row ? this.num(row.profit) : 0
    },

    /* days (sales, profit and number of transactions per day) */
    monthRows() {
      const profitMap = {}
      this.dailyProfit.forEach((p) => { profitMap[String(p.date || '').slice(0, 10)] = this.num(p.profit) })
      return this.monthlySales.map((s) => {
        const key = String(s.date || '').slice(0, 10)
        return { key, total: this.num(s.total), profit: profitMap[key] ?? 0, tx: this.num(s.transactions) }
      })
    },
    /* True when at least one day this month has a sale (drives the empty-state notes). */
    hasAnySales() { return this.monthRows.some((r) => r.total > 0 || r.tx > 0) },
    yesterdayRow() { return this.monthRows.find((r) => r.key === this.yesterdayKey) || null },
    calAvg() {
      const k = this.calMetric
      const rows = this.monthRows.filter((r) => r[k] > 0)
      return rows.length ? rows.reduce((a, r) => a + r[k], 0) / rows.length : 0
    },
    peakKey() {
      const k = this.calMetric
      let best = null
      for (const r of this.monthRows) {
        if (r[k] > 0 && (!best || r[k] > best[k])) best = r
      }
      return best ? best.key : null
    },

    /* ── KPI CARDS (+ decorative sparklines of the last 14 days) ── */
    series() {
      const now = new Date()
      const y = now.getFullYear()
      const m = now.getMonth()
      const end = now.getDate()
      const start = Math.max(1, end - 13)
      const map = {}
      this.monthRows.forEach((r) => { map[r.key] = r })
      const out = { total: [], profit: [], tx: [], avg: [] }
      for (let d = start; d <= end; d++) {
        const r = map[`${y}-${pad(m + 1)}-${pad(d)}`]
        out.total.push(r ? r.total : 0)
        out.profit.push(r ? r.profit : 0)
        out.tx.push(r ? r.tx : 0)
        out.avg.push(r && r.tx ? r.total / r.tx : 0)
      }
      return out
    },
    kpis() {
      const s = this.series
      const yr = this.yesterdayRow
      const margin = this.num(this.todaySales) ? ((this.todaysProfit / this.num(this.todaySales)) * 100).toFixed(1) : '0.0'
      return [
        { key: 'sales', label: 'Sales today', icon: 'fa-solid fa-cart-shopping', tone: 'orange',
          trend: this.todayTrend, sub: this.num(this.todaySales) > 0 ? 'Sales so far' : 'No sales yet today', spark: this.sparkPaths(s.total) },
        { key: 'tx', label: 'Transactions', icon: 'fa-solid fa-receipt', tone: 'blue',
          trend: this.makeTrend(this.transactionsToday, yr ? yr.tx : null),
          sub: `${this.formatNumber(this.itemsSoldToday)} ${this.num(this.itemsSoldToday) === 1 ? 'item' : 'items'} sold`, spark: this.sparkPaths(s.tx) },
        { key: 'profit', label: 'Profit today', icon: 'fa-solid fa-coins', tone: 'green',
          trend: this.makeTrend(this.todaysProfit, yr ? yr.profit : null),
          sub: this.num(this.todaySales) > 0 ? `${margin}% margin` : 'No profit yet today', spark: this.sparkPaths(s.profit) },
        { key: 'avg', label: 'Average sale', icon: 'fa-solid fa-chart-simple', tone: 'violet',
          trend: this.makeTrend(this.avgTodaySale, yr && yr.tx ? yr.total / yr.tx : null),
          sub: this.num(this.transactionsToday) > 0 ? 'Per transaction' : 'No transactions yet', spark: this.sparkPaths(s.avg) },
      ]
    },

    /* ── SALES OVERVIEW BAR CHART ─────────────────────────── */
    chart() {
      const now = new Date()
      const y = now.getFullYear()
      const m = now.getMonth()
      const end = now.getDate()
      const week = this.chartRange === 'week'
      const start = week ? Math.max(1, end - 6) : 1
      const map = {}
      this.monthRows.forEach((r) => { map[r.key] = r })
      const rows = []
      for (let d = start; d <= end; d++) {
        const key = `${y}-${pad(m + 1)}-${pad(d)}`
        rows.push({ key, d, v: map[key] ? map[key].total : 0 })
      }
      const max = Math.max(...rows.map((r) => r.v), 0)
      const top = this.niceMax(max)
      let peakIdx = -1
      rows.forEach((r, i) => { if (r.v > 0 && (peakIdx < 0 || r.v > rows[peakIdx].v)) peakIdx = i })
      const step = rows.length > 16 ? 3 : rows.length > 9 ? 2 : 1
      const bars = rows.map((r, i) => ({
        ...r,
        pct: top ? (r.v / top) * 100 : 0,
        label: week ? new Date(r.key + 'T00:00:00').toLocaleDateString('en-US', { weekday: 'short' }) : String(r.d),
        showLabel: week || i % step === 0 || i === rows.length - 1,
        today: r.key === this.todayKey,
        peak: i === peakIdx,
      }))
      const ticks = [0, 1, 2, 3, 4].map((i) => ({ pct: i * 25, label: i === 0 ? '0' : this.compact((top * i) / 4) }))
      return { bars, ticks, hasData: max > 0 }
    },
    chartEmptyText() {
      return this.chartRange === 'week' ? 'No sales in the last 7 days' : `No sales yet in ${this.monthName}`
    },

    calendar() {
      const now = new Date()
      const y = now.getFullYear()
      const m = now.getMonth()
      const map = {}
      this.monthRows.forEach((r) => { map[r.key] = r })
      const max = Math.max(...this.monthRows.map((r) => r[this.calMetric]), 0)
      const cells = Array(new Date(y, m, 1).getDay()).fill(null)
      for (let d = 1; d <= this.daysInMonth; d++) {
        const key = `${y}-${pad(m + 1)}-${pad(d)}`
        const v = map[key] ? map[key][this.calMetric] : 0
        const ratio = max ? v / max : 0
        cells.push({ d, key, v, future: d > now.getDate(), level: v <= 0 ? 0 : ratio > 0.75 ? 4 : ratio > 0.5 ? 3 : ratio > 0.25 ? 2 : 1 })
      }
      return cells
    },
    activeRow() {
      const key = this.selectedKey ?? this.todayKey
      return this.monthRows.find((r) => r.key === key) || { key, total: 0, profit: 0, tx: 0 }
    },
    activeIsToday() { return this.activeRow.key === this.todayKey },
    activeIsBusiest() {
      const k = this.calMetric
      return this.peakKey === this.activeRow.key && this.monthRows.filter((r) => r[k] > 0).length > 1
    },
    activeLabel() { return new Date(this.activeRow.key + 'T00:00:00').toLocaleDateString('en-US', { weekday: 'long', month: 'short', day: 'numeric' }) },
    activeCost() { return Math.max(this.activeRow.total - this.activeRow.profit, 0) },
    activeMargin() { const r = this.activeRow; return r.total ? ((r.profit / r.total) * 100).toFixed(1) : '0.0' },
    activeProfitPct() { const r = this.activeRow; return r.total ? Math.min(100, Math.max(0, (r.profit / r.total) * 100)) : 0 },
    activeShare() {
      const k = this.calMetric
      const t = this.monthRows.reduce((a, r) => a + r[k], 0)
      return t ? ((this.activeRow[k] / t) * 100).toFixed(1) : '0.0'
    },
    activeVsAvg() {
      const avg = this.calAvg
      return avg ? ((this.activeRow[this.calMetric] - avg) / avg) * 100 : 0
    },

    /* sales mix (top MIX_LIMIT products by the chosen measure + one grey "Other items" slice) */
    mixRows() {
      const palette = ['#FB923C', '#8B5CF6', '#10B981']
      const m = this.mixMetric
      const val = (r) => (m === 'qty' ? r.qty : m === 'profit' ? r.profit : r.sales)
      const items = this.topSellingItems
        .map((i) => ({
          name: i.ProductName,
          sales: this.num(i.total_sales),
          qty: this.num(i.total_quantity),
          profit: this.num(i.total_profit),
        }))
        // A product sold at a loss has no share of the profit, so it stays out of that view.
        .filter((r) => m !== 'profit' || r.profit > 0)
        .sort((a, b) => val(b) - val(a))
        .slice(0, MIX_LIMIT)
        .map((r, idx) => ({ ...r, color: palette[idx], rank: idx + 1 }))

      if (m !== 'qty') {
        // Whatever the top products don't explain (other products + the shop's share of services).
        const otherSales = Math.max(this.num(this.monthlyTotal) - items.reduce((a, r) => a + r.sales, 0), 0)
        const otherProfit = Math.max(this.num(this.totalProfit) - items.reduce((a, r) => a + r.profit, 0), 0)
        const otherVal = m === 'profit' ? otherProfit : otherSales
        if (otherVal > 0.5) items.push({ name: 'Other items', sales: otherSales, profit: otherProfit, qty: null, color: '#A8A29E', rank: null })
      }
      const base = items.reduce((a, r) => a + val(r), 0) || 1
      return items.map((r) => ({ ...r, pct: (val(r) / base) * 100 }))
    },
    hasMix() { return this.mixRows.some((r) => r.pct > 0) },
    mixTotal() { return this.mixRows.reduce((a, r) => a + this.mixVal(r), 0) },
    mixNoun() { return { sales: 'sales', qty: 'units sold', profit: 'profit' }[this.mixMetric] },
    mixTotalLabel() { return { sales: 'Total sales', qty: 'Units sold', profit: 'Total profit' }[this.mixMetric] },
    mixEmptyTitle() {
      if (this.mixMetric === 'qty') return 'No units sold this month yet'
      if (this.mixMetric === 'profit') return 'No profit this month yet'
      return 'No sales this month yet'
    },
    focusIdx() { return this.hoverIdx ?? this.mixIdx },
    focusRow() { return this.focusIdx === null ? null : this.mixRows[this.focusIdx] || null },
    mixArcs() {
      const C = 2 * Math.PI * 74
      const gap = this.mixRows.length > 1 ? 3 : 0
      let acc = 0
      return this.mixRows.map((r) => {
        const full = (r.pct / 100) * C
        const arc = { len: Math.max(full - gap, 0.5), offset: -acc, C }
        acc += full
        return arc
      })
    },
    mixInsight() {
      const lead = this.mixRows.find((r) => r.rank === 1)
      if (!lead) return ''
      if (this.mixMetric === 'qty') return `${lead.name} is ${lead.pct.toFixed(1)}% of the units sold among your top products.`
      if (this.mixMetric === 'profit') return `${lead.name} earns ${lead.pct.toFixed(1)}% of ${this.monthName} profit.`
      return `${lead.name} brings in ${lead.pct.toFixed(1)}% of ${this.monthName} sales.`
    },
    mixConcentrated() {
      const lead = this.mixRows.find((r) => r.rank === 1)
      return this.mixMetric === 'sales' && !!lead && lead.pct >= 60
    },
    /* One-line takeaway under the Sales overview card. */
    insightText() {
      const t = this.todayTrend
      if (t.available && t.direction === 'up' && t.text !== 'New') return `Sales are up ${t.text} compared to yesterday.`
      if (t.available && t.direction === 'down') return `Sales are down ${t.text} compared to yesterday.`
      const base = this.mixInsight || 'Your sales will be summarised here.'
      return this.mixConcentrated ? `${base} Keep that product well stocked.` : base
    },
    insightIcon() {
      const t = this.todayTrend
      if (t.available && t.direction === 'up') return 'fa-solid fa-arrow-trend-up'
      if (t.available && t.direction === 'down') return 'fa-solid fa-arrow-trend-down'
      return 'fa-solid fa-lightbulb'
    },

    /* ── QUICK STATS ─────────────────────────────────────── */
    stockCoverage() {
      const total = this.num(this.inventorySummary.total_items)
      const active = this.num(this.inventorySummary.active_items)
      return total ? { total, active, pct: Math.min(100, Math.round((active / total) * 100)) } : null
    },
    quickStats() {
      const inv = this.inventorySummary
      const total = this.num(inv.total_items)
      const pctOf = (v) => (total ? Math.min(100, (v / total) * 100) : 0)
      const hand = this.num(inv.quantity_in_hand)
      const incoming = this.num(inv.quantity_to_receive)
      return [
        { key: 'hand', label: 'Stock in hand', value: this.formatNumber(this.anim.inHand), tone: 'blue', icon: 'fa-solid fa-cubes',
          pct: hand + incoming ? (hand / (hand + incoming)) * 100 : hand > 0 ? 100 : 0, sub: `${this.formatNumber(incoming)} incoming`, query: null, tip: 'hand' },
        { key: 'low', label: 'Low stock items', value: this.formatNumber(this.anim.low), tone: 'amber', icon: 'fa-solid fa-triangle-exclamation',
          pct: pctOf(this.lowStockCount), sub: this.lowStockCount > 0 ? 'Reorder soon' : 'Nothing running low', query: { stockFilter: 'low' }, tip: 'low' },
        { key: 'out', label: 'Out of stock', value: this.formatNumber(this.anim.out), tone: 'red', icon: 'fa-solid fa-circle-xmark',
          pct: pctOf(this.outOfStockCount), sub: this.outOfStockCount > 0 ? 'Restock now' : 'All available', query: { stockFilter: 'out' }, tip: 'out' },
        { key: 'active', label: 'Active products', value: this.formatNumber(this.inventorySummary.active_items), tone: 'green', icon: 'fa-solid fa-circle-check',
          pct: this.stockCoverage ? this.stockCoverage.pct : 0, sub: this.stockCoverage ? `${this.stockCoverage.pct}% of ${this.formatNumber(this.stockCoverage.total)} items` : 'No items yet', query: null, tip: 'cover' },
      ]
    },

    /* ── BOTTOM ROW ──────────────────────────────────────── */
    recentActivity() {
      const list = useNotificationsStore().notifications || []
      return list.slice(0, 4).map((n) => {
        const meta = ACTIVITY_META[n.type] || { icon: 'fa-solid fa-bell', tone: 'blue' }
        return { id: n.id, type: n.type, title: n.title, description: n.description, icon: meta.icon, tone: meta.tone, when: this.timeAgo(n.created_at) }
      })
    },
    cheer() {
      const t = this.todayTrend
      const to = this.canReports ? { name: 'reports' } : this.canPos ? '/point-of-sale' : null
      const cta = this.canReports ? 'View reports' : 'Open POS'
      if (t.available && t.direction === 'up' && t.text !== 'New') {
        return { tone: 'up', icon: 'fa-solid fa-arrow-trend-up', title: 'Keep up the great work!', text: `Your sales are ${t.text} higher than yesterday.`, to, cta }
      }
      if (t.available && t.direction === 'down') {
        return { tone: 'down', icon: 'fa-solid fa-flag-checkered', title: "Let's pick up the pace", text: `Sales are ${t.text} below yesterday. There's still time today.`, to: this.canPos ? '/point-of-sale' : null, cta: 'Open POS' }
      }
      return { tone: 'flat', icon: 'fa-solid fa-store', title: 'Ready for the day', text: 'Your first sale will show up here as soon as it happens.', to: this.canPos ? '/point-of-sale' : null, cta: 'Open POS' }
    },
    quickActions() {
      const list = []
      if (this.canPos) list.push({ label: 'New sale', to: '/point-of-sale', icon: 'fa-solid fa-cart-shopping', tone: 'orange' })
      if (this.canProducts) list.push({ label: 'Add product', to: '/products/create', icon: 'fa-solid fa-box-open', tone: 'green' })
      if (this.canReports) list.push({ label: 'View reports', to: '/reports', icon: 'fa-solid fa-chart-line', tone: 'violet' })
      list.push({ label: 'Settings', to: '/settings', icon: 'fa-solid fa-gear', tone: 'blue' })
      return list
    },
  },

  mounted() {
    try {
      const saved = JSON.parse(localStorage.getItem(TARGET_KEY) || '{}')
      if (['yesterday', 'average', 'custom'].includes(saved.mode)) this.targetMode = saved.mode
      this.customTarget = this.num(saved.custom)
    } catch (e) { /* no-op */ }

    // Tooltip housekeeping: close when tapping elsewhere or scrolling.
    this._onDocPointer = (e) => {
      const t = e.target
      if (!(t && t.closest && t.closest('[data-dash-tip]'))) this.tipClose()
    }
    this._onScroll = () => this.tipClose()
    document.addEventListener('pointerdown', this._onDocPointer, true)
    window.addEventListener('scroll', this._onScroll, { passive: true, capture: true })

    this.loadDashboard()
  },

  beforeUnmount() {
    this.requestSeq++
    cancelAnimationFrame(this.raf)
    cancelAnimationFrame(this.dayRaf)
    clearTimeout(this._tipTimer)
    document.removeEventListener('pointerdown', this._onDocPointer, true)
    window.removeEventListener('scroll', this._onScroll, { passive: true, capture: true })
  },

  methods: {
    num(v) { const n = Number(v); return Number.isFinite(n) ? n : 0 },
    formatNumber(n) { return Math.round(this.num(n)).toLocaleString('en-US') },
    price(v) { return this.num(v).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) },
    money(v) { return '₱' + this.price(v) },
    compact(v) { return Intl.NumberFormat('en', { notation: 'compact', maximumFractionDigits: 1 }).format(this.num(v)) },
    timeAgo(dateStr) {
      const diff = (Date.now() - new Date(dateStr)) / 1000
      if (!Number.isFinite(diff)) return ''
      if (diff < 60) return 'Just now'
      if (diff < 3600) return Math.floor(diff / 60) + 'm ago'
      if (diff < 86400) return Math.floor(diff / 3600) + 'h ago'
      return Math.floor(diff / 86400) + 'd ago'
    },

    /* Rounds a chart maximum up to a tidy axis value (1, 2, 2.5, 5 × 10ⁿ). */
    niceMax(v) {
      if (!(v > 0)) return 100
      const p = Math.pow(10, Math.floor(Math.log10(v)))
      const n = v / p
      return (n <= 1 ? 1 : n <= 2 ? 2 : n <= 2.5 ? 2.5 : n <= 5 ? 5 : 10) * p
    },
    /* Line + filled-area path for a decorative sparkline. */
    sparkPaths(values) {
      if (!values || values.length < 2 || !values.some((v) => v > 0)) return null
      const W = 120, H = 40, P = 4
      const max = Math.max(...values, 1)
      const pts = values.map((v, i) => [(i / (values.length - 1)) * W, H - P - (v / max) * (H - P * 2)])
      const line = 'M' + pts.map((p) => `${p[0].toFixed(1)} ${p[1].toFixed(1)}`).join(' L')
      return { line, area: `${line} L${W} ${H} L0 ${H} Z` }
    },

    /* Heatmap + donut value helpers */
    calValueText(v) { return this.calMetric === 'tx' ? `${this.formatNumber(v)} transactions` : this.money(v) },
    mixVal(r) { return this.mixMetric === 'qty' ? r.qty : this.mixMetric === 'profit' ? r.profit : r.sales },
    mixValueText(r) { return this.mixMetric === 'qty' ? this.formatNumber(r.qty) + ' units' : this.money(this.mixVal(r)) },

    kpiValue(k) {
      if (k.key === 'sales') return this.money(this.anim.today)
      if (k.key === 'tx') return this.formatNumber(this.anim.tx)
      if (k.key === 'profit') return this.money(this.anim.todayProfit)
      return this.money(this.anim.avg)
    },
    kpiTip(k) {
      if (k.key === 'sales') {
        return this.todayTrend.available
          ? this.todayTrendTip()
          : { title: 'Sales today', rows: [{ k: 'Sales so far', v: this.money(this.todaySales) }] }
      }
      return this.statTip({ tx: 'tx', profit: 'todayProfit', avg: 'avg' }[k.key])
    },
    qsTip(q) { return q.tip === 'cover' ? this.coverageTip() : this.tileTip(q.tip) },

    /* Props for a stock row: a router-link target when the role may open
       the Product List, nothing (so it stays a plain div) when it may not.
       Tooltip handlers are merged here because an element takes one v-bind object. */
    tileProps(query, getter) {
      const link = this.canProducts ? { to: { name: 'products', ...(query ? { query } : {}) } } : {}
      return Object.assign({}, link, getter ? this.tipBind(getter, { tap: false }) : {})
    },

    /* Props for a Recent activity row: opens the Inventory logs and passes the
       clicked entry's id as ?highlight=<id> so that page can highlight it. */
    actProps(n) {
      return this.canInvLogs
        ? { to: { name: 'inventory-logs', query: { highlight: String(n.id) } } }
        : {}
    },

    makeTrend(current, previous) {
      if (previous === null || previous === undefined) return { direction: 'flat', text: '', available: false }
      const prev = this.num(previous)
      const cur = this.num(current)
      if (!prev) return cur > 0 ? { direction: 'up', text: 'New', available: true } : { direction: 'flat', text: '0.0%', available: true }
      const change = ((cur - prev) / prev) * 100
      return { direction: change > 0.5 ? 'up' : change < -0.5 ? 'down' : 'flat', text: `${Math.abs(change).toFixed(1)}%`, available: true }
    },
    trendIcon(t) {
      return t.direction === 'up' ? 'fa-solid fa-arrow-trend-up' : t.direction === 'down' ? 'fa-solid fa-arrow-trend-down' : 'fa-solid fa-minus'
    },

    setTargetMode(mode) { this.targetMode = mode; this.saveTarget() },
    saveTarget() {
      if (!(this.customTarget >= 0)) this.customTarget = 0
      try { localStorage.setItem(TARGET_KEY, JSON.stringify({ mode: this.targetMode, custom: this.customTarget })) } catch (e) { /* no-op */ }
    },

    setChartRange(r) {
      if (this.chartRange === r) return
      this.chartRange = r
      this.tipClose()
      this.grow('barsReady')
    },

    /* day selection — count the amount up and regrow the split bar */
    selectDay(key) {
      this.selectedKey = key === this.todayKey ? null : key
      this.animateDay()
    },
    backToToday() {
      this.selectedKey = null
      this.animateDay()
    },
    animateDay() {
      this.animateTo({ day: this.activeRow.total }, 500, 'dayRaf')
      this.grow('splitReady')
    },

    /* sales mix */
    pickMix(i) { this.mixIdx = this.mixIdx === i ? null : i },
    setMixMetric(m) {
      if (this.mixMetric === m) return
      this.mixMetric = m
      this.mixIdx = null
      this.hoverIdx = null
      this.animateMix()
    },
    animateMix() {
      this.grow('mixReady')
    },

    /* ── TOOLTIP ENGINE (hover to open) ─────────────────────
       tipBind(getter) returns event handlers to spread onto any element with
       v-bind. `getter` builds the content lazily so it always reflects the
       latest data.
         • mouse / pen : shows on hover, above the element (flips below if no room)
         • touch       : shows on tap, hides after a few seconds or on next tap
         • keyboard    : shows on focus (keyboard focus only)
       Options:
         { pointer: true } anchor to the cursor (donut slices)
         { tap: false }    skip tap behaviour (element already does something on tap)
       The attribute is data-dash-tip on purpose: a plain `data-tip` is used by
       Layout.vue's own tooltip and would produce a duplicate popup. */
    tipBind(getter, opts = {}) {
      const tap = opts.tap !== false
      const pointer = opts.pointer === true
      return {
        'data-dash-tip': '',
        onPointerenter: (e) => this.tipShow(e, getter, pointer),
        onPointermove: (e) => { if (pointer) this.tipMove(e) },
        onPointerleave: (e) => this.tipHide(e),
        onFocus: (e) => this.tipFocus(e, getter),
        onBlur: () => this.tipClose(),
        onClick: (e) => { if (tap) this.tipTap(e, getter, pointer) },
      }
    },
    tipClampX(x) {
      const vw = window.innerWidth || 360
      const half = 128
      return Math.min(Math.max(x, half + 6), Math.max(vw - half - 6, half + 6))
    },
    tipAnchor(el) {
      if (!el || !el.getBoundingClientRect) return
      const r = el.getBoundingClientRect()
      this.tip.below = r.top < 190
      this.tip.x = this.tipClampX(r.left + r.width / 2)
      this.tip.y = this.tip.below ? r.bottom + 10 : r.top - 10
    },
    tipPointer(x, y) {
      this.tip.below = y < 170
      this.tip.x = this.tipClampX(x)
      this.tip.y = this.tip.below ? y + 20 : y - 14
    },
    tipSet(getter) {
      const c = getter() || {}
      this.tip.content = { title: c.title || '', rows: c.rows || [], note: c.note || '', color: c.color || '' }
      this.tip.show = true
    },
    tipShow(e, getter, pointer) {
      if (e.pointerType === 'touch') return
      clearTimeout(this._tipTimer)
      this.tipSet(getter)
      if (pointer) this.tipPointer(e.clientX, e.clientY)
      else this.tipAnchor(e.currentTarget)
    },
    tipMove(e) {
      if (e.pointerType === 'touch' || !this.tip.show) return
      this.tipPointer(e.clientX, e.clientY)
    },
    tipHide(e) {
      if (e && e.pointerType === 'touch') return
      this.tipClose()
    },
    tipClose() {
      clearTimeout(this._tipTimer)
      this.tip.show = false
    },
    tipFocus(e, getter) {
      const el = e.currentTarget
      if (!el || !el.matches || !el.matches(':focus-visible')) return
      this.tipSet(getter)
      this.tipAnchor(el)
    },
    tipTap(e, getter, pointer) {
      if (e.pointerType !== 'touch' && e.pointerType !== 'pen') return
      clearTimeout(this._tipTimer)
      this.tipSet(getter)
      if (pointer) this.tipPointer(e.clientX, e.clientY)
      else this.tipAnchor(e.currentTarget)
      this._tipTimer = setTimeout(() => this.tipClose(), 3200)
    },

    /* ── TOOLTIP CONTENT ─────────────────────────────────── */
    goalTip() {
      const t = this.target
      const labels = { yesterday: 'Yesterday', average: 'Daily average', custom: 'Custom target' }
      const rows = [{ k: 'Sales today', v: this.money(this.todaySales) }]
      if (t > 0) {
        const diff = this.num(this.todaySales) - t
        rows.push({ k: labels[this.targetMode], v: this.money(t) })
        rows.push({ k: 'Progress', v: this.goalPct + '%' })
        rows.push({ k: diff >= 0 ? 'Past target' : 'Still needed', v: this.money(Math.abs(diff)), tone: diff >= 0 ? 'good' : 'warn' })
      } else {
        rows.push({ k: 'Target', v: 'Not set' })
      }
      return { title: 'Daily target', rows }
    },
    monthTip() {
      const avg = this.dayOfMonth ? this.num(this.monthlyTotal) / this.dayOfMonth : 0
      const rows = [
        { k: 'Days passed', v: `${this.dayOfMonth} of ${this.daysInMonth}` },
        { k: 'Days left', v: String(this.daysInMonth - this.dayOfMonth) },
        { k: 'Sales so far', v: this.money(this.monthlyTotal) },
        { k: 'Average per day', v: this.money(avg) },
      ]
      return { title: `${this.monthName} progress`, rows, note: 'The bar shows how much of the month has passed.' }
    },
    todayTrendTip() {
      const diff = this.num(this.todaySales) - this.num(this.yesterdayTotal)
      return {
        title: 'Today vs yesterday',
        rows: [
          { k: 'Today', v: this.money(this.todaySales) },
          { k: 'Yesterday', v: this.money(this.yesterdayTotal) },
          { k: diff >= 0 ? 'Ahead by' : 'Behind by', v: this.money(Math.abs(diff)), tone: diff >= 0 ? 'good' : 'bad' },
        ],
      }
    },
    monthTrendTip() {
      const diff = this.num(this.monthlyTotal) - this.num(this.lastMonthTotal)
      return {
        title: 'This month vs last month',
        rows: [
          { k: `${this.monthName} so far`, v: this.money(this.monthlyTotal) },
          { k: 'Last month in full', v: this.money(this.lastMonthTotal) },
          { k: diff >= 0 ? 'Ahead by' : 'To go', v: this.money(Math.abs(diff)), tone: diff >= 0 ? 'good' : 'warn' },
        ],
      }
    },
    statTip(key) {
      const today = this.num(this.todaySales)
      const marginToday = today ? ((this.todaysProfit / today) * 100).toFixed(1) : '0.0'
      switch (key) {
        case 'tx':
          return { title: 'Transactions today', rows: [
            { k: 'Completed sales', v: this.formatNumber(this.transactionsToday) },
            { k: 'Items per sale', v: this.transactionsToday ? (this.num(this.itemsSoldToday) / this.num(this.transactionsToday)).toFixed(1) : '0.0' },
            { k: 'Items sold', v: this.formatNumber(this.itemsSoldToday) },
          ] }
        case 'avg':
          return { title: 'Average sale', note: 'Sales today divided by transactions.', rows: [
            { k: 'Average sale', v: this.money(this.avgTodaySale) },
            { k: 'Sales today', v: this.money(this.todaySales) },
            { k: 'Transactions', v: this.formatNumber(this.transactionsToday) },
          ] }
        case 'todayProfit':
          return { title: 'Profit today', rows: [
            { k: 'Profit', v: this.money(this.todaysProfit), tone: 'good' },
            { k: 'Sales', v: this.money(this.todaySales) },
            { k: 'Margin', v: marginToday + '%' },
          ] }
        case 'profit':
          return { title: `${this.monthName} profit`, rows: [
            { k: 'Profit', v: this.money(this.totalProfit), tone: 'good' },
            { k: 'Sales so far', v: this.money(this.monthlyTotal) },
            { k: 'Margin', v: this.monthMarginPct + '%' },
          ] }
        case 'margin':
          return { title: 'Profit margin', note: 'Profit divided by sales for the month so far.', rows: [
            { k: 'Margin', v: this.monthMarginPct + '%' },
            { k: 'Profit', v: this.money(this.totalProfit), tone: 'good' },
            { k: 'Sales', v: this.money(this.monthlyTotal) },
          ] }
        case 'best': {
          const d = this.bestDay
          if (!d) return { title: 'Best day', note: 'No sales recorded yet this month.' }
          const share = this.num(this.monthlyTotal) ? ((d.total / this.num(this.monthlyTotal)) * 100).toFixed(1) : '0.0'
          return { title: 'Best day of the month', rows: [
            { k: 'Date', v: this.bestDayLabel },
            { k: 'Sales', v: this.money(d.total) },
            { k: 'Profit', v: this.money(d.profit), tone: 'good' },
            { k: 'Share of month', v: share + '%' },
          ] }
        }
        default:
          return { title: '' }
      }
    },
    dayTip(key) {
      const r = this.monthRows.find((x) => x.key === key) || { total: 0, profit: 0, tx: 0 }
      const title = new Date(key + 'T00:00:00').toLocaleDateString('en-US', { weekday: 'long', month: 'short', day: 'numeric' })
      if (!(r.total > 0 || r.tx > 0)) return { title, note: 'No sales on this day.' }
      const margin = r.total ? ((r.profit / r.total) * 100).toFixed(1) : '0.0'
      const avg = this.calAvg
      const vs = avg ? ((r[this.calMetric] - avg) / avg) * 100 : 0
      return { title, rows: [
        { k: 'Transactions', v: this.formatNumber(r.tx) },
        { k: 'Sales', v: this.money(r.total) },
        { k: 'Profit', v: this.money(r.profit), tone: 'good' },
        { k: 'Margin', v: margin + '%' },
        { k: 'Vs daily average', v: `${vs >= 0 ? '+' : ''}${vs.toFixed(1)}%`, tone: vs >= 0 ? 'good' : 'bad' },
      ] }
    },
    splitTip(kind) {
      const r = this.activeRow
      const isProfit = kind === 'profit'
      const value = isProfit ? r.profit : this.activeCost
      const pct = r.total ? (value / r.total) * 100 : 0
      return {
        title: isProfit ? 'Profit' : 'Cost of goods',
        color: isProfit ? '#10b981' : '#eab308',
        rows: [
          { k: 'Amount', v: this.money(value) },
          { k: 'Share of sales', v: pct.toFixed(1) + '%' },
          { k: 'Total sales', v: this.money(r.total) },
        ],
      }
    },
    mixTip(r) {
      if (!r) return { title: '' }
      const shareLabel = { sales: 'Share of sales', qty: 'Share of units', profit: 'Share of profit' }[this.mixMetric]
      const rows = [{ k: shareLabel, v: r.pct.toFixed(1) + '%' }, { k: 'Sales', v: this.money(r.sales) }]
      if (r.profit !== null && r.profit !== undefined) {
        rows.push({ k: 'Profit', v: this.money(r.profit), tone: r.profit >= 0 ? 'good' : 'bad' })
      }
      if (r.qty !== null) {
        if (r.sales) rows.push({ k: 'Margin', v: ((r.profit / r.sales) * 100).toFixed(1) + '%' })
        rows.push({ k: 'Units sold', v: this.formatNumber(r.qty) })
        rows.push({ k: 'Average price', v: this.money(r.qty ? r.sales / r.qty : 0) })
      } else {
        rows.push({ k: 'Includes', v: 'All other products' })
      }
      if (r.rank) rows.unshift({ k: 'Rank', v: '#' + r.rank })
      return { title: r.name, color: r.color, rows }
    },
    coverageTip() {
      const c = this.stockCoverage
      if (!c) return { title: '' }
      return { title: 'Item coverage', note: 'Active items are the ones available to sell.', rows: [
        { k: 'Active', v: this.formatNumber(c.active), tone: 'good' },
        { k: 'Inactive', v: this.formatNumber(Math.max(c.total - c.active, 0)) },
        { k: 'Total items', v: this.formatNumber(c.total) },
        { k: 'Active share', v: c.pct + '%' },
      ] }
    },
    tileTip(kind) {
      const hint = this.canProducts ? 'Select to open the product list.' : ''
      if (kind === 'hand') {
        return { title: 'Stock in hand', note: hint, rows: [
          { k: 'On the shelf', v: this.formatNumber(this.inventorySummary.quantity_in_hand) },
          { k: 'Incoming', v: this.formatNumber(this.inventorySummary.quantity_to_receive) },
        ] }
      }
      if (kind === 'low') {
        return { title: 'Low stock', note: ('Still available, but at or below the reorder level. ' + hint).trim(), rows: [
          { k: 'Items', v: this.formatNumber(this.lowStockCount), tone: this.lowStockCount > 0 ? 'warn' : '' },
        ] }
      }
      return { title: 'Out of stock', note: ('Cannot be sold until restocked. ' + hint).trim(), rows: [
        { k: 'Items', v: this.formatNumber(this.outOfStockCount), tone: this.outOfStockCount > 0 ? 'bad' : '' },
      ] }
    },

    /* ── ENTRANCE ANIMATION ─────────────────────────────────
       Counts numbers from their current value to the target with an
       ease-out curve. `rafKey` lets the day-picker run its own tween.
       Honors reduced motion. */
    animateTo(targets, duration = 800, rafKey = 'raf') {
      cancelAnimationFrame(this[rafKey])

      if (prefersReducedMotion()) {
        Object.assign(this.anim, targets)
        return
      }

      const from = {}
      Object.keys(targets).forEach((k) => { from[k] = this.anim[k] })
      const start = performance.now()

      const tick = (now) => {
        const p = Math.min((now - start) / duration, 1)
        if (p >= 1) {
          Object.assign(this.anim, targets)
          return
        }
        const e = 1 - Math.pow(1 - p, 3)
        Object.keys(targets).forEach((k) => {
          this.anim[k] = from[k] + (targets[k] - from[k]) * e
        })
        this[rafKey] = requestAnimationFrame(tick)
      }
      this[rafKey] = requestAnimationFrame(tick)
    },

    /* Resets a flag to false, waits for the DOM to render that 0-width
       state, then flips it to true so the CSS transition actually plays. */
    async grow(flag) {
      this[flag] = false
      await this.$nextTick()
      void document.body.offsetHeight
      requestAnimationFrame(() => requestAnimationFrame(() => { this[flag] = true }))
    },

    animateBars() {
      this.grow('barsReady')
      this.grow('splitReady')
    },

    animateAll() {
      this.animateTo({
        today: this.num(this.todaySales),
        month: this.num(this.monthlyTotal),
        tx: this.num(this.transactionsToday),
        items: this.num(this.itemsSoldToday),
        avg: this.avgTodaySale,
        todayProfit: this.todaysProfit,
        profit: this.num(this.totalProfit),
        margin: Number(this.monthMarginPct),
        inHand: this.num(this.inventorySummary.quantity_in_hand),
        low: this.lowStockCount,
        out: this.outOfStockCount,
        day: this.activeRow.total,
      })
      this.animateBars()
      this.animateMix()
    },

    /* data */
    async fetchTotal(range) {
      try {
        const res = await api.get(DASHBOARD_URL, { params: { date_range: range } })
        return this.num(res.data?.monthlyTotal)
      } catch (err) {
        console.error(`Comparison fetch failed (${range}):`, err)
        return null
      }
    },
    async loadDashboard() {
      const seq = ++this.requestSeq
      this.loading = true
      this.loadError = ''
      this.tipClose()
      try {
        const [res, yesterday, lastMonth] = await Promise.all([
          api.get(DASHBOARD_URL, { params: { date_range: 'this_month' } }),
          this.fetchTotal('yesterday'),
          this.fetchTotal('last_month'),
        ])
        if (seq !== this.requestSeq) return
        Object.assign(this, res.data)
        this.yesterdayTotal = yesterday
        this.lastMonthTotal = lastMonth
        this.barsReady = false      // bars mount at 0 width…
        this.splitReady = false
        this.mixReady = false
        this.firstLoad = false
        await this.$nextTick()
        if (seq !== this.requestSeq) return
        this.animateAll()           // …then numbers count up and bars grow
      } catch (err) {
        if (seq !== this.requestSeq) return
        console.error('Dashboard load error:', err)
        this.loadError = err?.response?.data?.message || 'Could not load the dashboard. Check your connection and try again.'
        this.firstLoad = false
      } finally {
        if (seq === this.requestSeq) this.loading = false
      }
    },
  },
}
</script>

<style scoped>
.dash {
  /* Brand tokens come from Layout.vue (:root). Fallbacks keep this page safe on its own. */
  --d-bg: var(--c-bg); --d-surface: var(--c-surface); --d-raised: var(--c-surface-raised); --d-sunken: var(--c-surface-sunken);
  --d-border: var(--c-border); --d-border-strong: var(--c-border-strong);
  --d-text: var(--c-text-primary); --d-text-2: var(--c-text-secondary); --d-muted: var(--c-text-muted); --d-faint: var(--c-text-faint);
  --d-accent: var(--brand, #ea580c);
  --d-accent-soft: var(--brand-soft, rgba(234,88,12,.10));
  --d-accent-border: var(--brand-border, rgba(234,88,12,.30));
  --d-green: #10b981; --d-green-soft: rgba(16,185,129,.12);
  --d-blue: #3b82f6; --d-blue-soft: rgba(59,130,246,.12);
  --d-violet: #8b5cf6; --d-violet-soft: rgba(139,92,246,.12);
  --d-red: #f43f5e; --d-red-soft: rgba(244,63,94,.12);
  --d-amber: #eab308; --d-amber-soft: rgba(234,179,8,.15);
  --d-orange: #ea580c; --d-orange-soft: rgba(234,88,12,.12);

  --d-shadow: 0 1px 2px rgba(28,18,10,.04), 0 8px 24px -14px rgba(28,18,10,.14);
  --d-shadow-hover: 0 2px 4px rgba(28,18,10,.05), 0 16px 36px -16px rgba(28,18,10,.22);
  --d-ease: cubic-bezier(.16, 1, .3, 1);
  --d-gap: 12px;

  display: flex; flex-direction: column; gap: var(--d-gap);
  font-family: 'Inter', system-ui, sans-serif;
  -webkit-font-smoothing: antialiased;
  -webkit-tap-highlight-color: transparent;
}
html[data-theme="dark"] .dash {
  --d-accent-soft: rgba(251,138,60,.16); --d-accent-border: rgba(251,138,60,.36);
  --d-green-soft: rgba(16,185,129,.16); --d-blue-soft: rgba(59,130,246,.18); --d-violet-soft: rgba(139,92,246,.2);
  --d-red-soft: rgba(244,63,94,.16); --d-amber-soft: rgba(234,179,8,.18); --d-orange-soft: rgba(251,138,60,.18);
  --d-shadow: 0 1px 2px rgba(0,0,0,.3), 0 12px 32px -14px rgba(0,0,0,.55);
  --d-shadow-hover: 0 2px 4px rgba(0,0,0,.35), 0 20px 44px -16px rgba(0,0,0,.7);
}
.dash button:focus-visible, .dash a:focus-visible, .dash input:focus-visible, .dash [tabindex]:focus-visible { outline: 2px solid var(--d-accent); outline-offset: 2px; }
.dash-body { display: flex; flex-direction: column; gap: var(--d-gap); transition: opacity .2s ease; }
.dash-body.is-loading { opacity: .7; }
.green { color: var(--d-green); }
.red { color: var(--d-red); }
.muted { margin: 12px 0 0; font-size: 12.5px; color: var(--d-muted); }

/* ── welcome heading (no background — plain text on the page) ── */
.banner { padding: 2px 2px 4px; }
.banner-title { margin: 0; font-size: clamp(19px, 2.1vw, 25px); font-weight: 800; letter-spacing: -.025em; line-height: 1.15; color: var(--d-text); overflow-wrap: anywhere; }
.banner-sub { margin: 3px 0 0; font-size: 13px; color: var(--d-muted); }

/* ── buttons / links ── */
.link-btn { display: inline-flex; align-items: center; gap: 6px; border: none; background: transparent; cursor: pointer; font: inherit; font-size: 12.5px; font-weight: 700; color: var(--d-accent); padding: 5px 9px; border-radius: 8px; text-decoration: none; white-space: nowrap; transition: background-color .15s ease; }
.link-btn i { font-size: 9px; transition: transform .2s var(--d-ease); }

/* ── notices ── */
.notices { display: flex; flex-direction: column; gap: 6px; }
.notice {
  display: flex; align-items: center; gap: 10px; min-height: 38px; padding: 5px 8px 5px 12px;
  border-radius: 10px; border-left-width: 4px; font-size: 12.5px; line-height: 1.35;
}
.notice > span { flex: 1; min-width: 0; color: var(--d-text-2); }
.notice strong { color: var(--d-text); font-weight: 700; }
.notice > i { width: 22px; height: 22px; border-radius: 6px; display: flex; align-items: center; justify-content: center; font-size: 11px; flex-shrink: 0; }
.notice--error { background: var(--d-red-soft); border: 1px solid rgba(244,63,94,.28); border-left: 4px solid var(--d-red); }
.notice--error > i { color: var(--d-red); background: rgba(244,63,94,.16); }
.notice--warn { background: var(--d-amber-soft); border: 1px solid rgba(234,179,8,.34); border-left: 4px solid var(--d-amber); }
.notice--warn > i { color: var(--d-amber); background: rgba(234,179,8,.2); }
.notice-btn { flex-shrink: 0; border: 1px solid var(--d-accent-border); background: transparent; cursor: pointer; font: inherit; font-size: 12px; font-weight: 700; color: var(--d-accent); padding: 4px 12px; border-radius: 8px; text-decoration: none; white-space: nowrap; transition: background-color .15s ease; }

/* ── cards ── */
.card {
  position: relative; min-width: 0; padding: 14px 16px;
  background: var(--d-surface);
  border: 1px solid var(--d-border); border-radius: 14px;
  box-shadow: var(--d-shadow);
  transition: box-shadow .25s var(--d-ease), border-color .25s ease;
}
.card-header { display: flex; align-items: flex-start; justify-content: space-between; gap: 12px; flex-wrap: wrap; margin-bottom: 10px; }
.card-header--tight { align-items: center; margin-bottom: 8px; }
.card-head-l { display: flex; align-items: center; gap: 10px; min-width: 0; }
.card-icon {
  width: 32px; height: 32px; border-radius: 10px; flex-shrink: 0;
  display: flex; align-items: center; justify-content: center; font-size: 13px;
  color: var(--d-accent); background: var(--d-accent-soft);
  box-shadow: inset 0 0 0 1px var(--d-accent-border);
}
.card-icon--blue   { color: var(--d-blue);   background: var(--d-blue-soft);   box-shadow: inset 0 0 0 1px rgba(59,130,246,.22); }
.card-icon--violet { color: var(--d-violet); background: var(--d-violet-soft); box-shadow: inset 0 0 0 1px rgba(139,92,246,.24); }
.card-icon--green  { color: var(--d-green);  background: var(--d-green-soft);  box-shadow: inset 0 0 0 1px rgba(16,185,129,.24); }
.card-icon--amber  { color: #ca8a04;         background: var(--d-amber-soft);  box-shadow: inset 0 0 0 1px rgba(234,179,8,.3); }
.card-title { font-size: 14.5px; font-weight: 700; color: var(--d-text); margin: 0; letter-spacing: -.015em; }
.card-sub { margin: 2px 0 0; font-size: 12px; color: var(--d-muted); }

.row-main { display: grid; grid-template-columns: minmax(0, 2fr) minmax(0, 1fr); gap: var(--d-gap); align-items: stretch; }
.row-two { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); gap: var(--d-gap); align-items: stretch; }
.row-bottom { display: grid; grid-template-columns: minmax(0, 1.15fr) minmax(0, 1.25fr) minmax(0, 1fr); gap: var(--d-gap); align-items: stretch; }
.chip { font-size: 10.5px; font-weight: 700; letter-spacing: .02em; color: var(--d-accent); background: var(--d-accent-soft); border: 1px solid var(--d-accent-border); padding: 2px 10px; border-radius: 20px; white-space: nowrap; }
.chip--live { color: var(--d-green); background: var(--d-green-soft); border-color: rgba(16,185,129,.28); }

/* ── segmented control ── */
.seg { display: inline-flex; gap: 2px; padding: 3px; background: var(--d-sunken); border: 1px solid var(--d-border); border-radius: 11px; }
.seg-btn { border: none; background: transparent; cursor: pointer; font: inherit; font-size: 12px; font-weight: 600; color: var(--d-muted); padding: 5px 10px; border-radius: 8px; white-space: nowrap; transition: background-color .2s ease, color .2s ease, box-shadow .2s ease; }
.seg-btn--active { background: var(--d-accent); color: #fff; box-shadow: 0 2px 8px -2px color-mix(in srgb, var(--d-accent) 60%, transparent); }
.seg--sm .seg-btn { padding: 5px 11px; font-size: 11.5px; }

/* ── trend + numbers ── */
.kpi-trend { font-size: 11px; font-weight: 700; padding: 2px 7px; border-radius: 20px; display: inline-flex; align-items: center; gap: 4px; cursor: default; }
.kpi-trend i { font-size: 9.5px; }
.kpi-trend.up { color: var(--d-green); background: var(--d-green-soft); }
.kpi-trend.down { color: var(--d-red); background: var(--d-red-soft); }
.kpi-trend.flat { color: var(--d-muted); background: var(--d-raised); }
.trend-line { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; margin: 6px 0 0; font-size: 12.5px; color: var(--d-muted); }
.big-value { margin: 0; font-size: clamp(26px, 3vw, 34px); font-weight: 800; color: var(--d-text); letter-spacing: -.04em; line-height: 1.02; font-variant-numeric: tabular-nums; overflow-wrap: anywhere; }
.big-value--sm { font-size: clamp(24px, 2.4vw, 30px); }

/* ── empty-state notes (small inline indicators) ── */
.empty-note { display: flex; align-items: center; gap: 8px; margin: 8px 0 0; padding: 7px 10px; border-radius: 10px; background: var(--d-sunken); border: 1px dashed var(--d-border-strong); font-size: 12px; line-height: 1.4; color: var(--d-muted); }
.empty-note i { flex-shrink: 0; font-size: 12px; color: var(--d-faint); }
.empty-note span { min-width: 0; }
.empty-note--block { margin: 0 0 12px; }
.empty-note--day { margin: 12px 0 0; }
.empty-note--qs { margin: 0 0 8px; }

/* ── KPI cards ── */
.kpi-row { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: var(--d-gap); }
.kpi {
  --k: var(--d-blue); --k-soft: var(--d-blue-soft);
  display: flex; align-items: center; gap: 12px; padding: 12px 14px; overflow: hidden; cursor: default;
  background: linear-gradient(135deg, var(--k-soft), transparent 75%), var(--d-surface);
  border-color: color-mix(in srgb, var(--k) 24%, var(--d-border));
}
.kpi--blue   { --k: #3b82f6; --k-soft: rgba(59,130,246,.12); }
.kpi--green  { --k: #10b981; --k-soft: rgba(16,185,129,.12); }
.kpi--orange { --k: #fb923c; --k-soft: rgba(251,146,60,.14); }
.kpi--violet { --k: #8b5cf6; --k-soft: rgba(139,92,246,.13); }
.kpi-ico { width: 42px; height: 42px; border-radius: 12px; flex-shrink: 0; display: flex; align-items: center; justify-content: center; font-size: 17px; color: var(--k); background: color-mix(in srgb, var(--k) 16%, var(--d-surface)); box-shadow: inset 0 0 0 1px color-mix(in srgb, var(--k) 22%, transparent); }
.kpi-main { min-width: 0; flex: 1; position: relative; z-index: 1; }
.kpi-label { margin: 0; font-size: 12px; font-weight: 600; color: var(--d-text-2); }
.kpi-value { margin: 2px 0 0; font-size: clamp(18px, 1.7vw, 22px); font-weight: 800; color: var(--d-text); letter-spacing: -.03em; line-height: 1.1; font-variant-numeric: tabular-nums; overflow-wrap: anywhere; }
.kpi-foot { display: flex; align-items: center; gap: 6px; flex-wrap: wrap; margin: 4px 0 0; font-size: 11px; color: var(--d-muted); }
.kpi-spark { position: absolute; right: 8px; bottom: 8px; width: 36%; height: 34px; overflow: visible; pointer-events: none; opacity: .95; }
.spark-line { fill: none; stroke: var(--k); stroke-width: 2.25; stroke-linecap: round; stroke-linejoin: round; vector-effect: non-scaling-stroke; stroke-dasharray: 1; stroke-dashoffset: 1; transition: stroke-dashoffset 1.4s var(--d-ease) .15s; }
.spark-line.is-on { stroke-dashoffset: 0; }
.spark-area { opacity: 0; transition: opacity 1s ease .5s; }
.spark-area.is-on { opacity: 1; }
/* no data yet: dotted flat line */
.kpi-spark--empty { opacity: 1; }
.kpi-spark--empty line { stroke: var(--k); stroke-width: 2.25; stroke-dasharray: 1 6; stroke-linecap: round; vector-effect: non-scaling-stroke; opacity: .55; }

/* ── sales overview ── */
.card--so { display: flex; flex-direction: column; }
.so-grid { display: grid; grid-template-columns: minmax(0, .95fr) minmax(0, 1.25fr); gap: 0; flex: 1 1 auto; }
.so-pane { min-width: 0; padding: 0 16px; }
.so-pane:first-child { padding-left: 0; }
.so-pane:last-child { padding-right: 0; border-left: 1px solid var(--d-border); }
.pane-head { display: flex; align-items: center; justify-content: space-between; gap: 10px; flex-wrap: wrap; margin-bottom: 8px; }
.pane-title { margin: 0; font-size: 13px; font-weight: 700; color: var(--d-text-2); }
.so-insight { display: flex; align-items: center; gap: 10px; margin: 12px 0 0; padding: 8px 12px; border-radius: 10px; background: var(--d-accent-soft); border: 1px solid var(--d-accent-border); font-size: 12.5px; font-weight: 600; color: var(--d-text-2); }
.so-insight i { color: var(--d-accent); font-size: 12px; }
.so-foot { margin-top: 4px; display: flex; justify-content: flex-end; }

.mix { display: flex; flex-direction: column; align-items: stretch; gap: 8px; }
.donut { position: relative; width: min(150px, 100%); aspect-ratio: 1; margin: 0 auto; }
.donut svg { display: block; width: 100%; height: 100%; overflow: visible; }
.donut-track { fill: none; stroke: var(--d-sunken); stroke-width: 22; }
.donut-seg { fill: none; stroke-width: 22; stroke-linecap: butt; cursor: pointer; outline: none; transition: stroke-dasharray 1s var(--d-ease), stroke-width .2s ease, opacity .2s ease; }
.donut-seg.is-on { stroke-width: 28; }
.donut-seg.is-dim { opacity: .28; }
.donut-center { position: absolute; inset: 0; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 2px; padding: 0 36px; text-align: center; pointer-events: none; }
.donut-center strong { font-size: 18px; font-weight: 800; color: var(--d-text); letter-spacing: -.03em; font-variant-numeric: tabular-nums; }
.dc-name { max-width: 100%; font-size: 12px; font-weight: 600; color: var(--d-text-2); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.dc-sub { font-size: 11px; color: var(--d-muted); line-height: 1.3; }

/* donut with no data: dashed ghost ring */
.mix-empty { display: flex; flex-direction: column; align-items: center; gap: 6px; text-align: center; padding: 0 8px 8px; }
.mix-empty .donut { margin-bottom: 4px; }
.donut-track--ghost { stroke: var(--d-border-strong); stroke-width: 14; stroke-dasharray: 3 9; stroke-linecap: round; }
.donut--ghost .donut-center strong { color: var(--d-muted); }

.mix-list { list-style: none; margin: 0; padding: 0; display: flex; flex-direction: column; gap: 2px; min-width: 0; }
.mix-list li { border: 1px solid transparent; border-radius: 10px; transition: background-color .2s ease, border-color .2s ease; }
.mix-list li.mix-item--sel { background: var(--d-accent-soft); border-color: var(--d-accent-border); }
.mix-row { display: flex; align-items: center; gap: 10px; width: 100%; padding: 6px 8px; border: none; border-radius: 10px; background: transparent; font: inherit; color: inherit; text-align: left; cursor: pointer; touch-action: manipulation; transition: background-color .2s ease; }
.mix-row--on { background: var(--d-raised); }
.mix-dot { width: 10px; height: 10px; border-radius: 50%; flex-shrink: 0; }
.mix-name { flex: 1; min-width: 0; font-size: 12.5px; font-weight: 600; color: var(--d-text); overflow-wrap: anywhere; }
.mix-amt { font-size: 12px; color: var(--d-muted); white-space: nowrap; font-variant-numeric: tabular-nums; }
.mix-pct { min-width: 44px; text-align: right; font-size: 12.5px; font-weight: 700; color: var(--d-text-2); font-variant-numeric: tabular-nums; }
.mix-detail { display: grid; grid-template-columns: repeat(auto-fit, minmax(92px, 1fr)); gap: 10px; margin: 0; padding: 2px 12px 12px 30px; }
.mix-detail dt { font-size: 11.5px; color: var(--d-muted); }
.mix-detail dd { margin: 2px 0 0; font-size: 13px; font-weight: 700; color: var(--d-text); font-variant-numeric: tabular-nums; }

/* bar chart */
.chart { display: flex; flex-direction: column; gap: 6px; padding-top: 30px; }
.chart-area { position: relative; height: 150px; }
.gl { position: absolute; left: 0; right: 0; height: 0; border-top: 1px dashed var(--d-border); }
.gl span { position: absolute; left: 0; top: -8px; width: 40px; font-size: 11px; color: var(--d-faint); font-variant-numeric: tabular-nums; background: var(--d-surface); }
.gl:first-of-type { border-top-style: solid; }
.bars { position: absolute; left: 46px; right: 0; top: 0; bottom: 0; display: flex; align-items: flex-end; gap: 6px; }
.bar { flex: 1; min-width: 0; height: 100%; display: flex; align-items: flex-end; justify-content: center; cursor: default; border-radius: 8px; }
.bar-fill {
  position: relative; display: block; width: min(44px, 78%); min-height: 0; border-radius: 8px 8px 3px 3px;
  background: linear-gradient(180deg, #ffc08f, #fb923c);
  transition: height 1s var(--d-ease), filter .2s ease;
}
.bar-fill--today { background: linear-gradient(180deg, #fb923c, #f97316); }
.bar-fill--peak { background: linear-gradient(180deg, #fb923c, #f97316); }
/* days with no sales keep a thin stub so the axis never looks empty */
.bar-fill--zero { min-height: 4px; border-radius: 3px; background: var(--d-border-strong); }
.bar:hover .bar-fill, .bar:focus-visible .bar-fill { filter: brightness(1.1); }
.bar-pill {
  position: absolute; left: 50%; bottom: calc(100% + 10px); transform: translateX(-50%);
  padding: 4px 10px; border-radius: 999px; background: #f97316; color: #fff;
  font-size: 11.5px; font-weight: 700; white-space: nowrap; font-variant-numeric: tabular-nums;
  box-shadow: 0 6px 14px -6px rgba(249,115,22,.5); pointer-events: none;
}
.bar-pill::after { content: ''; position: absolute; left: 50%; top: 100%; transform: translateX(-50%); border: 5px solid transparent; border-top-color: #f97316; }
.chart-empty { position: absolute; left: 46px; right: 0; top: 0; bottom: 0; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 8px; text-align: center; pointer-events: none; }
.chart-empty i { width: 34px; height: 34px; border-radius: 10px; display: flex; align-items: center; justify-content: center; font-size: 14px; color: var(--d-faint); background: var(--d-sunken); }
.chart-empty span { padding: 3px 12px; border-radius: 999px; background: var(--d-surface); border: 1px dashed var(--d-border-strong); font-size: 12px; font-weight: 600; color: var(--d-muted); }
.chart-x { display: flex; gap: 6px; margin-left: 46px; }
.chart-x span { flex: 1; min-width: 0; text-align: center; font-size: 11.5px; color: var(--d-muted); white-space: nowrap; }
.chart-x span.is-hidden { visibility: hidden; }
.chart-x span.is-today { color: var(--d-accent); font-weight: 700; }

/* ── quick stats ── */
.card--qs { display: flex; flex-direction: column; }
.qs-list { display: flex; flex-direction: column; gap: 2px; }
.qs {
  --q: var(--d-blue);
  display: flex; align-items: center; gap: 12px; padding: 7px 8px; border-radius: 10px; text-decoration: none; color: inherit;
  border: 1px solid transparent; transition: background-color .15s ease, border-color .15s ease;
}
.qs--blue  { --q: #3b82f6; } .qs--amber { --q: #ca8a04; } .qs--red { --q: #f43f5e; } .qs--green { --q: #10b981; }
.qs--static { cursor: default; }
.qs-ico { width: 34px; height: 34px; border-radius: 10px; flex-shrink: 0; display: flex; align-items: center; justify-content: center; font-size: 13px; color: var(--q); background: color-mix(in srgb, var(--q) 14%, var(--d-surface)); }
.qs-body { flex: 1; min-width: 0; display: flex; flex-direction: column; gap: 4px; }
.qs-top { display: flex; align-items: baseline; justify-content: space-between; gap: 8px; }
.qs-label { font-size: 12.5px; font-weight: 600; color: var(--d-text); }
.qs-value { font-size: 15px; font-weight: 800; color: var(--q); letter-spacing: -.02em; font-variant-numeric: tabular-nums; }
.qs-track { display: block; height: 6px; border-radius: 6px; background: var(--d-sunken); overflow: hidden; }
.qs-fill { display: block; height: 100%; border-radius: 7px; background: var(--q); transition: width 1.1s var(--d-ease); }
.qs-sub { font-size: 11px; color: var(--d-muted); }

.link-list { display: flex; flex-direction: column; gap: 2px; margin-top: auto; padding-top: 8px; border-top: 1px solid var(--d-border); }
.card--qs .qs-list { margin-bottom: 8px; }
.link-list a { display: flex; align-items: center; gap: 10px; padding: 6px 8px; border-radius: 10px; font-size: 13px; font-weight: 600; color: var(--d-text-2); text-decoration: none; transition: background-color .15s ease, color .15s ease; }
.link-list a i:first-child { width: 24px; height: 24px; border-radius: 7px; display: flex; align-items: center; justify-content: center; background: var(--d-sunken); color: var(--d-muted); font-size: 11.5px; transition: background-color .15s ease, color .15s ease; }
.link-list a i:last-child { margin-left: auto; font-size: 9px; color: var(--d-faint); transition: transform .2s var(--d-ease); }

/* ── progress (daily target + month) ── */
.goal { margin-top: 12px; }
.goal-head { display: flex; align-items: center; justify-content: space-between; gap: 8px; min-height: 24px; font-size: 12px; font-weight: 600; color: var(--d-text-2); margin-bottom: 6px; }
.goal-head strong { font-weight: 700; color: var(--d-text); font-variant-numeric: tabular-nums; }
.goal-input { display: inline-flex; align-items: center; gap: 4px; padding: 4px 10px; border: 1px solid var(--d-border-strong); border-radius: 9px; background: var(--d-sunken); color: var(--d-muted); font-weight: 700; transition: border-color .15s ease, box-shadow .15s ease; }
.goal-input:focus-within { border-color: var(--d-accent); box-shadow: 0 0 0 3px var(--d-accent-soft); }
.goal-input input { width: 90px; border: none; background: transparent; font: inherit; font-weight: 700; color: var(--d-text); text-align: right; outline: none; }
.goal-track { position: relative; height: 8px; border-radius: 8px; background: var(--d-sunken); box-shadow: inset 0 1px 2px rgba(28,18,10,.08); overflow: hidden; cursor: default; touch-action: manipulation; }
.goal-fill { height: 100%; border-radius: 10px; background: linear-gradient(90deg, #fb923c, #fdba74); transition: width 1.1s var(--d-ease), filter .2s ease; }
.goal-fill--done { background: linear-gradient(90deg, #059669, var(--d-green)); }
.goal-fill--blue { background: linear-gradient(90deg, #7c3aed, var(--d-violet)); }
.goal-sub { margin: 6px 0 0; font-size: 11.5px; color: var(--d-muted); }

.mini-stats { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 8px; margin: 12px 0 0; }
.ms { padding: 8px 12px; background: var(--d-raised); border: 1px solid var(--d-border); border-radius: 12px; min-width: 0; cursor: default; transition: border-color .2s ease; }
.mini-stats dt { display: flex; align-items: center; gap: 6px; font-size: 11.5px; font-weight: 500; color: var(--d-muted); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.mini-stats dt i { font-size: 10px; color: var(--d-faint); }
.mini-stats dd { margin: 3px 0 0; font-size: 14.5px; font-weight: 700; color: var(--d-text); letter-spacing: -.01em; font-variant-numeric: tabular-nums; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.mini-stats dd.green { color: var(--d-green); }
.ms-sub { display: block; margin-top: 3px; font-size: 11.5px; color: var(--d-muted); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }

/* ── busiest days heatmap ── */
.cal-layout { display: grid; grid-template-columns: minmax(0, 1.3fr) minmax(0, 1fr); gap: 16px; align-items: start; }
.cal { display: grid; grid-template-columns: repeat(7, minmax(0, 1fr)); gap: 4px; --lv: 249,115,22; }
.cal--tx { --lv: 139,92,246; }
.cal-dow { text-align: center; font-size: 11px; font-weight: 600; letter-spacing: .04em; color: var(--d-faint); padding-bottom: 2px; }
.cal-day {
  aspect-ratio: 2.1; border: 1px solid transparent; border-radius: 8px; cursor: pointer;
  font: inherit; font-size: 12px; font-weight: 600; font-variant-numeric: tabular-nums; color: var(--d-text-2);
  touch-action: manipulation;
  transition: transform .15s var(--d-ease), border-color .15s ease, box-shadow .15s ease, background-color .3s ease;
}
.cal-day:disabled { cursor: default; opacity: .35; }
.cal-day--today { border-color: var(--d-text-2); }
.cal-day--sel { border-color: rgb(var(--lv)); box-shadow: 0 0 0 3px rgba(var(--lv), .28); color: var(--d-text); }
.cal-day--peak { position: relative; }
.cal-day--peak::after { content: '★'; position: absolute; top: 3px; right: 5px; font-size: 10px; line-height: 1; color: currentColor; }
.lv0 { background: var(--d-sunken); }
.lv1 { background: rgba(var(--lv), .14); }
.lv2 { background: rgba(var(--lv), .28); }
.lv3 { background: rgba(var(--lv), .48); color: var(--d-text); }
.lv4 { background: rgba(var(--lv), .72); color: var(--d-text); }
.cal-scale { grid-column: 1 / -1; display: flex; align-items: center; justify-content: flex-end; gap: 4px; margin-top: 8px; font-size: 11px; color: var(--d-muted); }
.cal-scale i { width: 14px; height: 14px; border-radius: 4px; }
.cal-scale span:first-child { margin-right: 3px; }
.cal-scale span:last-child { margin-left: 3px; }

.day { padding: 12px 14px; background: var(--d-raised); border: 1px solid var(--d-border); border-radius: 14px; min-width: 0; }
.day-head { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; min-height: 28px; }
.day-title { margin: 0; font-size: 13.5px; font-weight: 700; color: var(--d-text); }
.day-head .link-btn { margin-left: auto; }
.day-value { margin: 4px 0 8px; font-size: 20px; font-weight: 800; color: var(--d-text); letter-spacing: -.035em; font-variant-numeric: tabular-nums; overflow-wrap: anywhere; }
.split-bar { display: flex; gap: 3px; height: 10px; border-radius: 10px; overflow: hidden; }
.split-seg { display: block; height: 100%; cursor: default; transition: width 1s var(--d-ease), filter .2s ease; touch-action: manipulation; }
.split-seg--profit { background: linear-gradient(90deg, #059669, var(--d-green)); border-radius: 10px 3px 3px 10px; }
.split-seg--cost { background: linear-gradient(90deg, #ca8a04, #facc15); border-radius: 3px 10px 10px 3px; }
.split-legend { display: flex; gap: 16px; margin-top: 9px; font-size: 11.5px; color: var(--d-muted); }
.split-legend span { display: inline-flex; align-items: center; gap: 6px; }
.sl { width: 8px; height: 8px; border-radius: 50%; }
.sl--profit { background: var(--d-green); }
.sl--cost { background: var(--d-amber); }
.facts { margin: 8px 0 0; border-top: 1px solid var(--d-border); }
.facts > div { display: flex; justify-content: space-between; gap: 10px; padding: 4px 0; border-bottom: 1px solid var(--d-border); }
.facts > div:last-child { border-bottom: none; padding-bottom: 0; }
.facts dt { font-size: 12px; color: var(--d-muted); }
.facts dd { margin: 0; font-size: 12.5px; font-weight: 700; color: var(--d-text); font-variant-numeric: tabular-nums; text-align: right; }

/* ── recent activity ── */
.act-list { list-style: none; margin: 0; padding: 0; display: flex; flex-direction: column; gap: 2px; }
.act {
  --a: var(--d-blue);
  display: flex; align-items: center; gap: 10px; padding: 5px 8px; border-radius: 10px;
  color: inherit; text-decoration: none;
  border: 1px solid transparent;
  transition: background-color .15s ease, border-color .15s ease;
}
.act--link { cursor: pointer; }
.act--green { --a: #10b981; } .act--amber { --a: #ca8a04; } .act--red { --a: #f43f5e; } .act--violet { --a: #8b5cf6; } .act--blue { --a: #3b82f6; }
.act-ico { width: 30px; height: 30px; border-radius: 9px; flex-shrink: 0; display: flex; align-items: center; justify-content: center; font-size: 13px; color: var(--a); background: color-mix(in srgb, var(--a) 14%, var(--d-surface)); }
.act-body { flex: 1; min-width: 0; display: flex; flex-direction: column; gap: 2px; }
.act-title { font-size: 13px; font-weight: 600; color: var(--d-text); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.act-desc { font-size: 12px; color: var(--d-muted); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.act-time { font-size: 11.5px; color: var(--d-faint); white-space: nowrap; align-self: flex-start; padding-top: 2px; }

/* ── cheer banner (plain surface card, tone shown only as a soft accent) ── */
.cheer {
  --ch: var(--d-accent);
  position: relative; overflow: hidden; isolation: isolate; display: flex; align-items: stretch; justify-content: space-between; gap: 12px;
  padding: 16px 20px; border-radius: 14px; min-height: 0;
  color: var(--d-text);
  background:
    radial-gradient(120% 140% at 100% 0%, color-mix(in srgb, var(--ch) 10%, transparent), transparent 62%),
    var(--d-surface);
  border: 1px solid color-mix(in srgb, var(--ch) 22%, var(--d-border));
  box-shadow: var(--d-shadow);
  transition: box-shadow .25s var(--d-ease);
}
.cheer--up   { --ch: var(--d-green); }
.cheer--down { --ch: var(--d-violet); }
/* fine diagonal texture, fading in from the right */
.cheer::before { content: ''; position: absolute; inset: 0; z-index: -1; pointer-events: none; background: repeating-linear-gradient(115deg, color-mix(in srgb, var(--ch) 9%, transparent) 0 1px, transparent 1px 22px); -webkit-mask-image: linear-gradient(90deg, transparent 35%, #000 100%); mask-image: linear-gradient(90deg, transparent 35%, #000 100%); }
/* hairline accent along the top edge */
.cheer::after { content: ''; position: absolute; left: 0; right: 0; top: 0; height: 2px; z-index: -1; pointer-events: none; background: linear-gradient(90deg, var(--ch), transparent 65%); opacity: .85; }
.cheer-copy { display: flex; flex-direction: column; align-items: flex-start; gap: 6px; min-width: 0; max-width: 62%; }
.cheer-badge { width: 30px; height: 30px; border-radius: 9px; display: flex; align-items: center; justify-content: center; color: var(--ch); background: color-mix(in srgb, var(--ch) 14%, var(--d-surface)); box-shadow: inset 0 0 0 1px color-mix(in srgb, var(--ch) 26%, transparent); font-size: 13px; }
.cheer-title { margin: 2px 0 0; font-size: 17px; font-weight: 800; letter-spacing: -.02em; line-height: 1.2; color: var(--d-text); }
.cheer-text { margin: 0; font-size: 12.5px; line-height: 1.5; color: var(--d-muted); }
.cheer-btn { margin-top: auto; display: inline-flex; align-items: center; gap: 8px; padding: 7px 14px; border-radius: 9px; background: var(--d-accent); color: #fff; font-size: 12.5px; font-weight: 700; text-decoration: none; box-shadow: 0 6px 14px -8px color-mix(in srgb, var(--d-accent) 70%, transparent); transition: transform .15s ease, box-shadow .2s ease; }
.cheer-btn i { font-size: 10px; transition: transform .2s var(--d-ease); }

/* ── quick actions ── */
.qa-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 8px; }
.qa { --qa: #ea580c; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 6px; padding: 10px 6px; border-radius: 12px; text-decoration: none; text-align: center; background: color-mix(in srgb, var(--qa) 9%, var(--d-surface)); border: 1px solid color-mix(in srgb, var(--qa) 18%, var(--d-border)); transition: transform .2s var(--d-ease), box-shadow .2s ease, border-color .2s ease; }
.qa--green { --qa: #10b981; } .qa--violet { --qa: #8b5cf6; } .qa--blue { --qa: #3b82f6; } .qa--orange { --qa: #ea580c; }
.qa-ico { width: 34px; height: 34px; border-radius: 10px; display: flex; align-items: center; justify-content: center; font-size: 14px; color: var(--qa); background: color-mix(in srgb, var(--qa) 16%, var(--d-surface)); }
.qa-label { font-size: 12px; font-weight: 600; color: var(--d-text); }

/* ── empty states ── */
.empty { display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 6px; text-align: center; padding: 20px 12px; }
.empty--sm { padding: 20px 8px; }
.card--so .empty { flex: 1 1 auto; }
.empty-ico { width: 52px; height: 52px; border-radius: 16px; display: flex; align-items: center; justify-content: center; font-size: 20px; color: var(--d-faint); background: var(--d-sunken); margin-bottom: 6px; }
.empty-title { margin: 0; font-size: 14px; font-weight: 700; color: var(--d-text-2); }
.empty-sub { margin: 0; font-size: 12.5px; color: var(--d-muted); max-width: 300px; line-height: 1.5; }

/* ── shared tooltip ── */
.tip {
  --tip-bg: rgba(255, 255, 255, .98); --tip-text: #1c1410; --tip-label: #78716c; --tip-note: #57534e;
  --tip-border: var(--c-border-strong, #e7e5e4); --tip-divider: rgba(28, 20, 16, .09); --tip-dot-ring: rgba(28, 20, 16, .12);
  --tip-good: #059669; --tip-warn: #b45309; --tip-bad: #e11d48;
  --tip-shadow: 0 12px 32px -10px rgba(28, 20, 16, .28), 0 2px 6px rgba(28, 20, 16, .08);

  position: fixed; z-index: 80; pointer-events: none;
  width: max-content; min-width: 150px; max-width: min(250px, calc(100vw - 16px));
  padding: 10px 12px 11px; border-radius: 12px;
  background: var(--tip-bg); color: var(--tip-text);
  border: 1px solid var(--tip-border);
  box-shadow: var(--tip-shadow);
  -webkit-backdrop-filter: blur(6px); backdrop-filter: blur(6px);
  opacity: 0; transform: translate(-50%, -100%) translateY(4px);
  transition: opacity .14s ease, transform .14s ease;
  font-size: 12px; line-height: 1.4;
}
html[data-theme="dark"] .tip {
  --tip-bg: rgba(28, 20, 16, .96); --tip-text: #faf5f0; --tip-label: #a8a29e; --tip-note: #d6d3d1;
  --tip-border: rgba(255, 255, 255, .08); --tip-divider: rgba(255, 255, 255, .12); --tip-dot-ring: rgba(255, 255, 255, .14);
  --tip-good: #34d399; --tip-warn: #fbbf24; --tip-bad: #fb7185;
  --tip-shadow: 0 12px 32px -8px rgba(10, 6, 3, .5), 0 2px 6px rgba(10, 6, 3, .25);
}
.tip--on { opacity: 1; transform: translate(-50%, -100%); }
.tip--below { transform: translate(-50%, 0) translateY(-4px); }
.tip--below.tip--on { transform: translate(-50%, 0); }
.tip-title { display: flex; align-items: center; gap: 7px; margin: 0; font-size: 12.5px; font-weight: 700; letter-spacing: -.005em; overflow-wrap: anywhere; }
.tip-dot { width: 9px; height: 9px; border-radius: 50%; flex-shrink: 0; box-shadow: 0 0 0 2px var(--tip-dot-ring); }
.tip-rows { margin: 8px 0 0; padding-top: 8px; border-top: 1px solid var(--tip-divider); display: flex; flex-direction: column; gap: 5px; }
.tip-row { display: flex; align-items: baseline; justify-content: space-between; gap: 16px; }
.tip-row dt { color: var(--tip-label); font-weight: 500; }
.tip-row dd { margin: 0; font-weight: 700; font-variant-numeric: tabular-nums; text-align: right; overflow-wrap: anywhere; }
.tip-good { color: var(--tip-good); }
.tip-warn { color: var(--tip-warn); }
.tip-bad { color: var(--tip-bad); }
.tip-note { margin: 8px 0 0; color: var(--tip-note); font-size: 11.5px; line-height: 1.45; }
.tip-title + .tip-note { margin-top: 5px; }

/* ── skeleton ── */
.sk-card { display: flex; flex-direction: column; gap: 16px; }
.sk { background: linear-gradient(90deg, var(--d-sunken) 25%, var(--d-raised) 50%, var(--d-sunken) 75%); background-size: 200% 100%; animation: sk 1.4s ease-in-out infinite; border-radius: 10px; }
@keyframes sk { to { background-position: -200% 0; } }
.sk-line { height: 14px; width: 35%; }
.sk-big { height: 40px; width: 55%; }
.sk-block { height: 90px; border-radius: 14px; }
.sk-tall { height: 240px; }

/* ── hover effects: only on devices that really hover ── */
@media (hover: hover) and (pointer: fine) {
  .link-btn:hover { background: var(--d-accent-soft); }
  .link-btn:hover i { transform: translateX(3px); }
  .notice-btn:hover { background: var(--d-accent-soft); }
  .card:hover { box-shadow: var(--d-shadow-hover); }
  .seg-btn:hover:not(.seg-btn--active) { color: var(--d-text); }
  .ms:hover { border-color: var(--d-accent-border); }
  .cal-day:hover:not(:disabled) { transform: scale(1.1); border-color: rgb(var(--lv)); box-shadow: 0 6px 14px -6px rgba(var(--lv), .6); z-index: 1; }
  .split-seg:hover { filter: brightness(1.12); }
  .mix-row:hover { background: var(--d-raised); }
  .qs:not(.qs--static):hover { background: var(--d-raised); border-color: var(--d-border); }
  .act--link:hover { background: var(--d-raised); border-color: var(--d-border); }
  .link-list a:hover { background: var(--d-raised); color: var(--d-accent); }
  .link-list a:hover i:first-child { background: var(--d-accent-soft); color: var(--d-accent); }
  .link-list a:hover i:last-child { transform: translateX(3px); color: var(--d-accent); }
  .cheer-btn:hover { transform: translateY(-1px); box-shadow: 0 10px 18px -8px color-mix(in srgb, var(--d-accent) 80%, transparent); filter: brightness(1.06); }
  .cheer-btn:hover i { transform: translateX(3px); }
  .qa:hover { transform: translateY(-2px); box-shadow: 0 10px 20px -14px var(--qa); border-color: color-mix(in srgb, var(--qa) 40%, var(--d-border)); }
}

/* ── responsive ── */
@media (max-width: 1280px) {
  .kpi-row { grid-template-columns: repeat(4, minmax(0, 1fr)); }
  .kpi-spark { display: none; }
  .row-bottom { grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); }
  .row-bottom > .cheer { grid-column: 1 / -1; order: -1; }
}
@media (max-width: 1100px) {
  .kpi-row { grid-template-columns: repeat(2, minmax(0, 1fr)); }
  .row-main, .row-two, .cal-layout { grid-template-columns: minmax(0, 1fr); }
  .cal-layout { gap: 20px; }
}
@media (max-width: 860px) {
  .so-grid { grid-template-columns: minmax(0, 1fr); gap: 24px; }
  .so-pane { padding: 0; }
  .so-pane:last-child { border-left: none; border-top: 1px solid var(--d-border); padding-top: 20px; }
  .cal-day { aspect-ratio: auto; min-height: 44px; }
  .row-bottom { grid-template-columns: minmax(0, 1fr); }
}

/* Phones */
@media (max-width: 600px) {
  .dash { --d-gap: 10px; }
  .card { padding: 12px 12px; border-radius: 12px; }
  .card-header { gap: 12px; margin-bottom: 14px; }
  .card-head-l { width: 100%; }
  .kpi-row { grid-template-columns: minmax(0, 1fr); }
  .kpi-spark { width: 34%; }
  .notice { flex-wrap: wrap; padding: 8px 10px 8px 12px; }
  .notice > span { flex-basis: calc(100% - 40px); }
  .notice-btn { flex-basis: 100%; text-align: center; padding: 9px 12px; }
  .seg { width: 100%; }
  .seg-btn { flex: 1; padding: 9px 8px; font-size: 12.5px; }
  .pane-head .seg { width: 100%; }
  .goal-track { height: 12px; }
  .goal-input input { width: 100px; font-size: 16px; } /* 16px stops iOS zooming into the field */
  .mini-stats { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 8px; }
  .mini-stats .ms:last-child { grid-column: 1 / -1; }
  .cal { gap: 5px; }
  .cal-day { min-height: 44px; border-radius: 9px; font-size: 12.5px; }
  .day { padding: 14px 12px; }
  .day-value { font-size: 21px; }
  .split-bar { height: 12px; }
  .chart-area { height: 140px; }
  .bars, .chart-x { gap: 3px; }
  .cheer { min-height: 0; padding: 14px 16px; }
  .cheer-copy { max-width: 70%; }
  .tip { min-width: 140px; max-width: calc(100vw - 20px); }
}
@media (max-width: 360px) {
  .big-value { font-size: 30px; }
  .cal { gap: 4px; }
  .mix-amt { display: none; }
  .day-value { font-size: 19px; }
  .qa-grid { grid-template-columns: minmax(0, 1fr); }
}

@media (prefers-reduced-motion: reduce) {
  .dash * { transition: none !important; animation: none !important; }
  .spark-line { stroke-dashoffset: 0; }
  .spark-area { opacity: 1; }
}
</style>