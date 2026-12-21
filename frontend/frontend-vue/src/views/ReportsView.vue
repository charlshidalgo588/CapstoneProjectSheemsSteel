<template>
  <Layout title="Reports">
    <div id="reports-print-area" class="reports">

      <!-- ── PAGE HEADER: title (+ export actions on phones, where the sticky bar stays compact) ── -->
      <header class="page-header">
        <div class="page-heading">
          <h1 class="page-title">Reports</h1>
          <p v-if="lastUpdated && !loading" class="page-updated">Updated {{ lastUpdated }}</p>
        </div>

        <!-- Phone-only export row (the desktop one lives in the sticky bar) -->
        <div class="report-toolbar report-toolbar--header" role="group" aria-label="Export this report">
          <button type="button" class="rt-btn" @click="copyReport" :disabled="copyState === 'copying' || loading">
            <i class="fa-solid" :class="copyState === 'copied' ? 'fa-check' : copyState === 'error' ? 'fa-triangle-exclamation' : 'fa-copy'"></i>
            {{ copyState === 'copied' ? 'Copied' : copyState === 'error' ? 'Failed' : 'Copy' }}
          </button>
          <button type="button" class="rt-btn" @click="exportCSV" :disabled="loading">
            <i class="fa-solid" :class="csvState === 'done' ? 'fa-check' : 'fa-file-csv'"></i>
            {{ csvState === 'done' ? 'Saved' : 'CSV' }}
          </button>
          <button type="button" class="rt-btn rt-btn--primary" @click="printReport" :disabled="loading || printing">
            <i class="fa-solid" :class="printing ? 'fa-spinner fa-spin' : 'fa-print'"></i>
            {{ printing ? 'Preparing…' : 'Print' }}
          </button>
        </div>
      </header>

      <!-- ── PERIOD BAR (sticky at the very top): group by + navigate + export actions.
           The "One day / Range of days" switch and the quick ranges now live inside the dropdown. ── -->
      <div class="period-bar" ref="periodBar" :style="{ top: stickyTop + 'px' }" role="group" aria-label="Report period">
        <!-- 1. Pick the unit: Day / Week / Month / Year -->
        <div class="seg" role="group" aria-label="Group report by">
          <button
            v-for="m in MODES"
            :key="m.key"
            type="button"
            class="seg-btn"
            :class="{ 'seg-btn--active': activeUnit === m.key }"
            :aria-pressed="activeUnit === m.key"
            @click="setUnit(m.key)"
          >
            {{ m.label }}
          </button>
        </div>

        <div class="period-nav">
          <button
            type="button"
            class="icon-btn"
            :disabled="!canGoPrev"
            :aria-label="`Previous ${modeNoun}`"
            :title="mode === 'range' ? `Go back ${rangeStepText}` : null"
            @click="shiftPeriod(-1)"
          >
            <i class="fa-solid fa-chevron-left"></i>
          </button>

          <!-- Custom calendar picker (replaces the native date / month / year inputs) -->
          <div class="picker" ref="pickerRoot">
            <button
              ref="pickerTrigger"
              type="button"
              class="picker-trigger"
              :class="{ 'picker-trigger--open': pickerOpen }"
              aria-haspopup="dialog"
              :aria-expanded="pickerOpen"
              :aria-label="`Choose ${modeNoun}. Selected: ${pickerLabel}`"
              @click="togglePicker"
            >
              <i class="fa-solid fa-calendar-days picker-ico"></i>
              <span>{{ pickerLabel }}</span>
              <i class="fa-solid fa-chevron-down picker-caret"></i>
            </button>

            <!-- Phones: dim the page behind the bottom-sheet picker -->
            <div v-if="pickerOpen" class="picker-backdrop" aria-hidden="true" @click="closePicker(true)"></div>

            <Transition name="pop">
              <div v-if="pickerOpen" class="picker-pop" role="dialog" :aria-label="`Choose ${modeNoun}`">
                <span class="pk-grab" aria-hidden="true"></span>

                <!-- One / Range switch (moved here from the sticky bar). Years have no range. -->
                <div class="seg seg--sm pk-span" role="group" :aria-label="`Show one ${activeUnit} or a range`">
                  <button
                    type="button"
                    class="seg-btn"
                    :class="{ 'seg-btn--active': mode !== 'range' }"
                    :aria-pressed="mode !== 'range'"
                    @click="setSpan('single', true)"
                  >{{ singleBtnLabel }}</button>
                  <button
                    type="button"
                    class="seg-btn"
                    :class="{ 'seg-btn--active': mode === 'range' }"
                    :aria-pressed="mode === 'range'"
                    @click="setSpan('range', true)"
                  >{{ rangeBtnLabel }}</button>
                </div>

                <!-- Range mode: shows what is being picked (From → To) -->
                <template v-if="showRangeHead">
                  <div class="pk-range">
                    <div class="pk-range-box" :class="{ 'pk-range-box--active': !pkDraftStart }">
                      <span>From</span>
                      <strong>{{ pkRangeFrom }}</strong>
                    </div>
                    <div class="pk-range-box" :class="{ 'pk-range-box--active': !!pkDraftStart }">
                      <span>To</span>
                      <strong>{{ pkRangeTo }}</strong>
                    </div>
                  </div>
                  <p class="pk-hint">{{ pkHintText }}</p>
                </template>

                <!-- Header: ‹ title › -->
                <div class="pk-head">
                  <button type="button" class="pk-nav" :disabled="!pkCanPrev" :class="{ 'pk-nav--hide': pickerView === 'years' }" aria-label="Previous" @click="pkShift(-1)">
                    <i class="fa-solid fa-chevron-left"></i>
                  </button>
                  <button type="button" class="pk-title" :disabled="pickerView === 'years'" @click="pkUp">
                    {{ pkTitle }}
                    <i v-if="pickerView !== 'years'" class="fa-solid fa-chevron-down"></i>
                  </button>
                  <button type="button" class="pk-nav" :disabled="!pkCanNext" :class="{ 'pk-nav--hide': pickerView === 'years' }" aria-label="Next" @click="pkShift(1)">
                    <i class="fa-solid fa-chevron-right"></i>
                  </button>
                </div>

                <!-- Days (Day mode picks a day, Week mode picks the week that day belongs to, Range of days / weeks picks start → end) -->
                <div v-if="pickerView === 'days'" class="pk-days" @mouseleave="pkHover(null)">
                  <span v-for="w in PK_WEEKDAYS" :key="w" class="pk-dow">{{ w }}</span>
                  <template v-for="(c, i) in pkDayCells" :key="i">
                    <span v-if="!c" class="pk-blank"></span>
                    <button
                      v-else
                      type="button"
                      class="pk-day"
                      :class="{
                        'pk-on': c.selected,
                        'pk-today': c.today,
                        'pk-mid': c.inRange,
                        'pk-edge-s': c.edge === 'start',
                        'pk-edge-e': c.edge === 'end',
                      }"
                      :disabled="c.future || c.tooFar"
                      :aria-pressed="c.selected"
                      :aria-label="c.title"
                      @mouseenter="pkHover(c.key)"
                      @focus="pkHover(c.key)"
                      @click="pkPickDay(c.key)"
                    >{{ c.d }}</button>
                  </template>
                </div>

                <!-- Months (also the start → end picker for a range of months) -->
                <div v-else-if="pickerView === 'months'" class="pk-grid" @mouseleave="pkHoverMonth(null)">
                  <button
                    v-for="c in pkMonthCells"
                    :key="c.key"
                    type="button"
                    class="pk-cell"
                    :class="{
                      'pk-on': c.selected,
                      'pk-today': c.today,
                      'pk-mid': c.inRange,
                      'pk-edge-s': c.edge === 'start',
                      'pk-edge-e': c.edge === 'end',
                    }"
                    :disabled="c.future || c.tooFar"
                    :aria-pressed="c.selected"
                    :aria-label="c.title"
                    @mouseenter="pkHoverMonth(c.key)"
                    @focus="pkHoverMonth(c.key)"
                    @click="pkPickMonth(c.m)"
                  >{{ c.label }}</button>
                </div>

                <!-- Years (also the start → end picker for a range of years) -->
                <div v-else class="pk-grid" @mouseleave="pkHoverYear(null)">
                  <button
                    v-for="c in pkYearCells"
                    :key="c.y"
                    type="button"
                    class="pk-cell"
                    :class="{
                      'pk-on': c.selected,
                      'pk-today': c.today,
                      'pk-mid': c.inRange,
                      'pk-edge-s': c.edge === 'start',
                      'pk-edge-e': c.edge === 'end',
                    }"
                    :disabled="c.tooFar"
                    :aria-pressed="c.selected"
                    @mouseenter="pkHoverYear(c.y)"
                    @focus="pkHoverYear(c.y)"
                    @click="pkPickYear(c.y)"
                  >{{ c.y }}</button>
                </div>

                <div class="pk-foot">
                  <button type="button" class="pk-link pk-link--muted" @click="closePicker(true)">Close</button>
                  <span v-if="mode === 'range'" class="pk-limit">{{ rangeLimitText }}</span>
                  <button v-else type="button" class="pk-link" :disabled="isCurrentPeriod" @click="pkGoCurrent">
                    <i class="fa-solid fa-location-crosshairs"></i>{{ currentLabel }}
                  </button>
                </div>
              </div>
            </Transition>
          </div>

          <button
            type="button"
            class="icon-btn"
            :disabled="!canGoNext"
            :aria-label="`Next ${modeNoun}`"
            :title="mode === 'range' ? `Go forward ${rangeStepText}` : null"
            @click="shiftPeriod(1)"
          >
            <i class="fa-solid fa-chevron-right"></i>
          </button>
        </div>

        <!-- Right side: status text + Copy / CSV / Print (hidden on phones; see header) -->
        <div class="period-end">
          <div class="period-status" aria-live="polite">
            <span v-if="loading" class="period-status-text period-status-text--busy">
              <i class="fa-solid fa-spinner fa-spin"></i> Updating…
            </span>
            <span v-else-if="lastUpdated" class="period-status-text">Updated {{ lastUpdated }}</span>
          </div>

          <div class="report-toolbar" role="group" aria-label="Export this report">
            <button type="button" class="rt-btn" @click="copyReport" :disabled="copyState === 'copying' || loading">
              <i class="fa-solid" :class="copyState === 'copied' ? 'fa-check' : copyState === 'error' ? 'fa-triangle-exclamation' : 'fa-copy'"></i>
              {{ copyState === 'copied' ? 'Copied' : copyState === 'error' ? 'Copy failed' : 'Copy' }}
            </button>
            <button type="button" class="rt-btn" @click="exportCSV" :disabled="loading">
              <i class="fa-solid" :class="csvState === 'done' ? 'fa-check' : 'fa-file-csv'"></i>
              {{ csvState === 'done' ? 'Saved' : 'CSV' }}
            </button>
            <button type="button" class="rt-btn rt-btn--primary" @click="printReport" :disabled="loading || printing">
              <i class="fa-solid" :class="printing ? 'fa-spinner fa-spin' : 'fa-print'"></i>
              {{ printing ? 'Preparing…' : 'Print' }}
            </button>
          </div>
        </div>
      </div>

      <!-- ── ERROR NOTICE ── -->
      <div v-if="loadError" class="notice" role="alert">
        <i class="fa-solid fa-triangle-exclamation"></i>
        <span>{{ loadError }}</span>
        <button type="button" class="link-btn" @click="loadReports">Try again</button>
      </div>

      <div class="report-body" :class="{ 'is-loading': loading }" :aria-busy="loading">

        <!-- ── 1. SUMMARY ── -->
        <section class="section" aria-labelledby="rp-summary">
          <h2 id="rp-summary" class="section-title">Summary</h2>

          <div class="summary-grid">
            <!-- Hero: sales + profit + margin -->
            <article class="stat stat--hero">
              <div class="hero-cols">
                <div class="hero-col hero-col--tip" tabindex="0" v-bind="tipBind(() => heroTip('sales'))">
                  <p class="stat-label">Total sales</p>
                  <p class="stat-value stat-value--xl">₱{{ price(animated.sales) }}</p>
                  <p v-if="salesTrend.available" class="trend-line">
                    <span class="trend-badge" :class="salesTrend.direction" tabindex="0" v-bind="tipBind(() => trendTip())">
                      <i :class="trendIcon"></i>{{ salesTrend.text }}
                    </span>
                    <span>vs {{ comparisonLabel }}</span>
                  </p>
                  <p v-else class="stat-note">No earlier period to compare.</p>
                </div>

                <div class="hero-col hero-col--profit hero-col--tip" tabindex="0" v-bind="tipBind(() => heroTip('profit'))">
                  <p class="stat-label">Profit</p>
                  <p class="stat-value stat-value--xl stat-value--green">₱{{ price(animated.profit) }}</p>
                  <p class="stat-note">{{ profitMarginPct }}% of sales</p>
                </div>
              </div>

              <div class="margin-meter">
                <div class="margin-head">
                  <span>Profit margin</span>
                  <strong>{{ profitMarginPct }}%</strong>
                </div>
                <div class="margin-track" role="progressbar" tabindex="0" :aria-valuenow="marginBarPct" aria-valuemin="0" aria-valuemax="100" :aria-label="`Profit margin ${profitMarginPct} percent`" v-bind="tipBind(() => marginTip())">
                  <div class="margin-fill" :style="{ width: marginBarPct + '%' }"></div>
                </div>
              </div>
            </article>

            <!-- Secondary KPIs -->
            <article v-for="s in secondaryStats" :key="s.key" class="stat stat--tip" :class="`stat--${s.tone}`" tabindex="0" v-bind="tipBind(() => statTip(s.key))">
              <span class="stat-icon" :class="`stat-icon--${s.tone}`"><i class="fa-solid" :class="s.icon"></i></span>
              <div class="stat-body">
                <p class="stat-label">{{ s.label }}</p>
                <p class="stat-value" :class="{ 'stat-value--text': s.text }">{{ s.value }}</p>
                <p class="stat-sub">{{ s.sub }}</p>
              </div>
            </article>
          </div>
        </section>

        <!-- ── 2. TREND ── -->
        <section class="card" aria-labelledby="rp-trend">
          <header class="card-head">
            <div class="card-head-l">
              <span class="card-icon"><i class="fa-solid fa-chart-line"></i></span>
              <div>
                <h2 id="rp-trend" class="card-title">{{ seriesWord }} sales and profit</h2>
                <p class="card-sub">
                  <span class="hint-pointer">Hover for exact values and margin.</span>
                  <span class="hint-touch">Tap the chart for exact values.</span>
                  Use the buttons to hide a line.
                </p>
              </div>
            </div>
            <div class="legend-row">
              <button
                type="button"
                class="legend-chip legend-chip--orange"
                :class="{ 'legend-chip--off': legendState[0] }"
                :aria-pressed="!legendState[0]"
                @click="toggleDataset(0)"
              >
                <span class="legend-dot"></span>Sales
              </button>
              <button
                type="button"
                class="legend-chip legend-chip--green"
                :class="{ 'legend-chip--off': legendState[1] }"
                :aria-pressed="!legendState[1]"
                @click="toggleDataset(1)"
              >
                <span class="legend-dot"></span>Profit
              </button>
            </div>
          </header>

          <div class="chart-area">
            <canvas id="salesTrendChart"></canvas>
            <p v-if="!chartRows.length && !loading" class="chart-empty">
              <i class="fa-solid fa-chart-line"></i>
              No sales recorded for this period.
            </p>
          </div>
        </section>

        <!-- ── 3. BUSIEST HEATMAP (adapts: Day → hours, Week / short Range → strip, Month / long Range → calendar, Year → months) ── -->
        <section class="card" aria-labelledby="rp-heat">
          <header class="card-head">
            <div class="card-head-l">
              <span class="card-icon card-icon--violet"><i class="fa-solid fa-table-cells"></i></span>
              <div>
                <h2 id="rp-heat" class="card-title">{{ heatTitle }}</h2>
                <p class="card-sub">{{ heatSub }}</p>
              </div>
            </div>
            <div class="seg seg--sm" role="group" aria-label="Heatmap metric">
              <button type="button" class="seg-btn" :class="{ 'seg-btn--active': calMetric === 'total' }" :aria-pressed="calMetric === 'total'" @click="calMetric = 'total'">Sales</button>
              <button type="button" class="seg-btn" :class="{ 'seg-btn--active': calMetric === 'tx' }" :aria-pressed="calMetric === 'tx'" @click="calMetric = 'tx'">Transactions</button>
            </div>
          </header>

          <div class="heat-layout">
            <div class="heat" :class="[`heat--${heatShape}`, { 'heat--tx': calMetric === 'tx', 'heat--dense': heatDense }]">
              <template v-if="heatShape === 'month'">
                <span v-for="(w, i) in weekdays" :key="'w' + i" class="heat-dow">{{ w }}</span>
              </template>

              <template v-for="(c, i) in heatCells" :key="i">
                <span v-if="!c" class="heat-blank"></span>
                <button
                  v-else
                  type="button"
                  class="heat-cell"
                  :class="[`lv${c.level}`, { 'heat-cell--sel': heatActive && c.key === heatActive.key, 'heat-cell--today': c.today, 'heat-cell--peak': c.key === heatPeakKey }]"
                  :disabled="c.future"
                  :aria-pressed="!!heatActive && c.key === heatActive.key"
                  :aria-label="`${c.title}: ${heatValueText(c)}`"
                  v-bind="tipBind(() => heatTip(c))"
                  @click="selectHeat(c.key)"
                >
                  <template v-if="heatShape === 'hour'">
                    <span class="hc-hour">{{ c.label }}</span>
                    <span class="hc-amt">{{ c.future ? '' : heatShort(c) }}</span>
                  </template>
                  <template v-else-if="heatShape === 'day'">
                    <span class="hc-dow">{{ c.label }}</span>
                    <span class="hc-num">{{ c.num }}</span>
                    <span class="hc-amt">{{ c.future ? '' : heatShort(c) }}</span>
                  </template>
                  <template v-else-if="heatShape === 'year'">
                    <span v-if="c.mon" class="hc-mon">{{ c.mon }}</span>
                    <span class="hc-month">{{ c.label }}</span>
                    <span class="hc-amt">{{ c.future ? '' : heatShort(c) }}</span>
                  </template>
                  <template v-else><span v-if="c.mon" class="hc-mon">{{ c.mon }}</span>{{ c.label }}</template>
                </button>
              </template>

              <div class="heat-scale"><span>{{ calMetric === 'tx' ? 'Quieter' : 'Less' }}</span><i class="lv0"></i><i class="lv1"></i><i class="lv2"></i><i class="lv3"></i><i class="lv4"></i><span>{{ calMetric === 'tx' ? 'Busier' : 'More' }}</span></div>
            </div>

            <div v-if="heatDetail" class="heat-day" aria-live="polite">
              <div class="heat-day-head">
                <h3 class="heat-day-title">{{ heatDetail.cell.title }}</h3>
                <span v-if="heatDetail.cell.today" class="chip chip--accent">{{ heatShape === 'year' ? 'This month' : mode === 'day' ? 'This hour' : 'Today' }}</span>
                <span v-if="heatDetail.isBusiest" class="chip chip--live">Busiest {{ heatCellWord }}</span>
                <button v-if="canOpenHeat" type="button" class="link-btn" @click="openHeatCell">{{ openHeatLabel }}</button>
              </div>
              <p class="heat-day-value">{{ calMetric === 'tx' ? formatNumber(heatDetail.cell.tx) + (heatDetail.cell.tx === 1 ? ' transaction' : ' transactions') : '₱' + price(heatDetail.cell.total) }}</p>

              <div v-if="heatDetail.cell.total > 0" class="split-wrap">
                <div class="split-bar" role="img" :aria-label="`Profit ${heatDetail.margin} percent of sales`">
                  <span class="split-seg split-seg--profit" tabindex="0" :style="{ width: (barsReady ? heatDetail.profitPct : 0) + '%' }" v-bind="tipBind(() => splitTip('profit'))"></span>
                  <span class="split-seg split-seg--cost" tabindex="0" :style="{ width: (barsReady ? 100 - heatDetail.profitPct : 0) + '%' }" v-bind="tipBind(() => splitTip('cost'))"></span>
                </div>
                <div class="split-legend"><span><i class="sl sl--profit"></i>Profit</span><span><i class="sl sl--cost"></i>Cost of goods</span></div>
              </div>
              <p v-else class="heat-muted">No sales in this {{ heatCellWord }}.</p>

              <dl class="facts">
                <div><dt>Transactions</dt><dd>{{ formatNumber(heatDetail.cell.tx) }}</dd></div>
                <div><dt>Sales</dt><dd>₱{{ price(heatDetail.cell.total) }}</dd></div>
                <div><dt>Profit</dt><dd class="pos">₱{{ price(heatDetail.cell.profit) }}</dd></div>
                <div><dt>Cost of goods</dt><dd>₱{{ price(heatDetail.cost) }}</dd></div>
                <div><dt>Margin</dt><dd>{{ heatDetail.margin }}%</dd></div>
                <div><dt>Share of {{ heatRangeWord }} {{ heatMetricNoun }}</dt><dd>{{ heatDetail.share }}%</dd></div>
                <div><dt>Vs {{ seriesWord.toLowerCase() }} average</dt><dd :class="heatDetail.vsAvg >= 0 ? 'pos' : 'neg'">{{ heatDetail.vsAvg >= 0 ? '+' : '' }}{{ heatDetail.vsAvg.toFixed(1) }}%</dd></div>
              </dl>
            </div>
          </div>

          <p v-if="!heatHasData && !loading" class="heat-note">
            <i class="fa-solid fa-calendar-xmark"></i>
            No sales recorded in this {{ heatRangeWord }}.
          </p>
        </section>

        <!-- ── 4. WHERE SALES COME FROM + INVENTORY ── -->
        <div class="content-grid">

          <section class="card" aria-labelledby="rp-mix">
            <header class="card-head">
              <div class="card-head-l">
                <span class="card-icon"><i class="fa-solid fa-chart-pie"></i></span>
                <div>
                  <h2 id="rp-mix" class="card-title">Where sales come from</h2>
                  <p class="card-sub">Share of {{ periodLabel || 'this period' }} {{ mixNoun }} by product</p>
                </div>
              </div>
              <div class="seg seg--sm" role="group" aria-label="Measure by">
                <button type="button" class="seg-btn" :class="{ 'seg-btn--active': topMetric === 'sales' }" :aria-pressed="topMetric === 'sales'" @click="setTopMetric('sales')">By sales</button>
                <button type="button" class="seg-btn" :class="{ 'seg-btn--active': topMetric === 'profit' }" :aria-pressed="topMetric === 'profit'" @click="setTopMetric('profit')">By profit</button>
                <button type="button" class="seg-btn" :class="{ 'seg-btn--active': topMetric === 'qty' }" :aria-pressed="topMetric === 'qty'" @click="setTopMetric('qty')">By units</button>
              </div>
            </header>

            <div v-if="hasMix" class="mix">
              <p class="mix-insight">
                <i class="fa-solid fa-lightbulb"></i>
                <span>{{ mixInsight }}<template v-if="mixConcentrated"> Most of your sales rely on this product, so keep it well stocked.</template></span>
              </p>

              <div class="mix-body">
                <div class="donut">
                  <svg viewBox="0 0 200 200" role="group" aria-label="Share of sales by product">
                    <circle class="donut-track" cx="100" cy="100" r="74" />
                    <circle
                      v-for="(a, i) in mixArcs" :key="'arc' + i"
                      class="donut-seg" :class="{ 'is-on': focusSlice === i, 'is-dim': focusSlice !== null && focusSlice !== i }"
                      cx="100" cy="100" r="74" transform="rotate(-90 100 100)"
                      :stroke="mixDonut[i].color"
                      :stroke-dasharray="`${barsReady ? a.len : 0} ${a.C}`"
                      :stroke-dashoffset="a.offset"
                      tabindex="0" role="button"
                      :aria-label="`${mixDonut[i].name}, ${mixDonut[i].pct.toFixed(1)} percent`"
                      v-bind="tipBind(() => mixTip(mixDonut[i]), { tap: false, pointer: true })"
                      @mouseenter="hoverSlice = i" @mouseleave="hoverSlice = null"
                      @focus="hoverSlice = i" @blur="hoverSlice = null"
                      @click="pickSlice(i)" @keydown.enter.prevent="pickSlice(i)" @keydown.space.prevent="pickSlice(i)"
                    />
                  </svg>
                  <div class="donut-center" aria-live="polite">
                    <template v-if="centerRow">
                      <strong>{{ centerRow.pct.toFixed(1) }}%</strong>
                      <span class="dc-name">{{ centerRow.name }}</span>
                      <span class="dc-sub">{{ mixValueText(centerRow) }}</span>
                    </template>
                    <template v-else>
                      <strong>{{ topMetric === 'qty' ? formatNumber(mixBase) : '₱' + compact(mixBase) }}</strong>
                      <span class="dc-name">{{ mixTotalLabel }}</span>
                      <span class="dc-sub">Hover or tap a slice</span>
                    </template>
                  </div>
                </div>

                <ul class="mix-list" :class="{ 'mix-list--all': showAllMix && mixList.length > MIX_PREVIEW }">
                  <li v-for="(r, i) in visibleMix" :key="r.key + i" :class="{ 'mix-item--sel': mixSel === i }">
                    <button
                      type="button"
                      class="mix-row"
                      :class="{ 'mix-row--on': focusSlice !== null && focusSlice === sliceOf(i) && mixSel !== i }"
                      :aria-pressed="mixSel === i"
                      v-bind="tipBind(() => mixTip(r), { tap: false })"
                      @click="pickMix(i)"
                      @mouseenter="hoverRow = i" @mouseleave="hoverRow = null"
                      @focus="hoverRow = i" @blur="hoverRow = null"
                    >
                      <span class="mix-top">
                        <i class="mix-dot" :style="{ background: r.color }"></i>
                        <span class="mix-name">{{ r.name }}</span>
                        <span class="mix-amt">{{ mixValueText(r) }}</span>
                        <span class="mix-pct">{{ r.pct.toFixed(1) }}%</span>
                      </span>
                      <span class="mix-bar"><span class="mix-bar-fill" :style="{ width: (barsReady ? r.pct : 0) + '%', background: r.color }"></span></span>
                    </button>
                    <dl v-if="mixSel === i" class="mix-detail">
                      <div><dt>Sales</dt><dd>₱{{ price(r.sales) }}</dd></div>
                      <div v-if="r.profit != null"><dt>Profit</dt><dd>₱{{ price(r.profit) }}</dd></div>
                      <template v-if="!r.isOther">
                        <div><dt>Margin</dt><dd>{{ r.sales ? ((r.profit / r.sales) * 100).toFixed(1) : '0.0' }}%</dd></div>
                        <div><dt>Units sold</dt><dd>{{ formatNumber(r.qty) }}</dd></div>
                        <div><dt>Average price</dt><dd>₱{{ price(r.qty ? r.sales / r.qty : 0) }}</dd></div>
                        <div v-if="r.category"><dt>Category</dt><dd>{{ r.category }}</dd></div>
                      </template>
                      <div v-else><dt>Includes</dt><dd>{{ r.isService ? 'Your share of extra services (worker pay excluded)' : 'Sales not tied to a listed product' }}</dd></div>
                    </dl>
                  </li>
                </ul>
              </div>

              <button
                v-if="mixList.length > MIX_PREVIEW"
                type="button"
                class="link-btn link-btn--block"
                @click="toggleShowAllMix"
              >
                {{ showAllMix ? 'Show fewer' : `Show all ${mixList.length} products` }}
              </button>
            </div>

            <p v-else class="empty">
              <i class="fa-solid fa-chart-pie"></i>
              No sales recorded for this period.
            </p>
          </section>

          <!-- Inventory: same low / out-of-stock rules as the Home dashboard -->
          <aside class="card" aria-labelledby="rp-inv">
            <header class="card-head">
              <div class="card-head-l">
                <span class="card-icon card-icon--amber"><i class="fa-solid fa-boxes-stacked"></i></span>
                <div>
                  <h2 id="rp-inv" class="card-title">Inventory</h2>
                  <p class="card-sub">Current stock. Not affected by the period above.</p>
                </div>
              </div>
            </header>

            <ul class="inv-list">
              <li
                v-for="box in inventorySummary"
                :key="invKey(box) || box.label"
                class="inv-row"
                :class="invTone(box) ? `inv-row--${invTone(box)}` : ''"
              >
                <component
                  :is="invLink(box) ? RouterLink : 'div'"
                  v-bind="invProps(box)"
                  class="inv-link"
                >
                  <span class="inv-icon"><i class="fa-solid" :class="inventoryIcon(box)"></i></span>
                  <span class="inv-text">
                    <span class="inv-label">{{ box.label }}</span>
                    <span v-if="invHint(box)" class="inv-hint">{{ invHint(box) }}</span>
                  </span>
                  <strong class="inv-value">{{ formatNumber(box.value) }}</strong>
                  <i v-if="invLink(box)" class="fa-solid fa-chevron-right inv-go"></i>
                </component>
              </li>
            </ul>

            <div v-if="stockCoverage" class="coverage">
              <div class="coverage-head">
                <span>{{ formatNumber(stockCoverage.active) }} of {{ formatNumber(stockCoverage.total) }} items well stocked</span>
                <strong>{{ stockCoverage.pct }}%</strong>
              </div>
              <div class="coverage-track" role="progressbar" tabindex="0" :aria-valuenow="stockCoverage.pct" aria-valuemin="0" aria-valuemax="100" v-bind="tipBind(() => coverageTip())">
                <div class="coverage-fill" :style="{ width: stockCoverage.pct + '%' }"></div>
              </div>
            </div>
          </aside>
        </div>

        <!-- ── 5. PEOPLE AND SERVICES: who buys · which services · who does the work ── -->
        <section class="card" aria-labelledby="rp-people">
          <header class="card-head">
            <div class="card-head-l">
              <span class="card-icon card-icon--violet"><i class="fa-solid fa-users"></i></span>
              <div>
                <h2 id="rp-people" class="card-title">People and services</h2>
                <p class="card-sub">{{ peopleTakeaway || 'Nothing recorded for this period.' }}</p>
              </div>
            </div>
            <div class="seg seg--sm" role="group" aria-label="Show">
              <button type="button" class="seg-btn" :class="{ 'seg-btn--active': peopleTab === 'customers' }" :aria-pressed="peopleTab === 'customers'" @click="setPeopleTab('customers')">Who buys</button>
              <button type="button" class="seg-btn" :class="{ 'seg-btn--active': peopleTab === 'services' }" :aria-pressed="peopleTab === 'services'" @click="setPeopleTab('services')">Services</button>
              <button type="button" class="seg-btn" :class="{ 'seg-btn--active': peopleTab === 'workers' }" :aria-pressed="peopleTab === 'workers'" @click="setPeopleTab('workers')">Who works</button>
            </div>
          </header>

          <ul v-if="peopleRows.length" class="pp-list">
            <li v-for="r in peopleRows" :key="r.key" class="pp-row" tabindex="0" v-bind="tipBind(() => peopleTip(r))">
              <div class="pp-top"><strong>{{ r.name }}</strong><span>{{ peso(r.value) }}</span></div>
              <div class="pp-bar">
                <template v-if="r.kept !== undefined">
                  <span class="pp-fill pp-fill--kept" :style="{ width: (barsReady && r.value ? r.pct * (r.kept / r.value) : 0) + '%' }"></span>
                  <span class="pp-fill pp-fill--paid" :style="{ width: (barsReady && r.value ? r.pct * (r.paid / r.value) : 0) + '%' }"></span>
                </template>
                <span v-else class="pp-fill pp-fill--sales" :style="{ width: (barsReady ? r.pct : 0) + '%' }"></span>
              </div>
              <p class="pp-sub">{{ r.sub }}<template v-if="r.kept !== undefined"> · shop kept {{ peso(r.kept) }}</template></p>
            </li>
          </ul>
          <p v-else class="empty">
            <i class="fa-solid fa-users"></i>
            Nothing recorded for this period.
          </p>

          <button
            v-if="peopleAllRows.length > PEOPLE_PREVIEW"
            type="button"
            class="link-btn link-btn--block"
            @click="showAllPeople = !showAllPeople"
          >
            {{ showAllPeople ? 'Show fewer' : `Show all ${peopleAllRows.length}` }}
          </button>

          <p v-if="peopleTab === 'customers' && walkIn.visits" class="pp-note">
            Walk-in sales (no customer name): {{ walkIn.visits }} {{ walkIn.visits === 1 ? 'sale' : 'sales' }} · {{ peso(walkIn.total) }}
          </p>
          <p v-if="peopleTab !== 'customers' && peopleRows.length" class="pp-legend">
            <i class="sl sl--profit"></i>Kept by shop
            <i class="sl pp-dot-paid"></i>Paid to worker
          </p>
        </section>

      </div>

      <!-- ══════════════════════════════════════════════════════
           PRINT SHEET — hidden on screen, the only thing printed.
      ══════════════════════════════════════════════════════ -->
      <div class="print-sheet" aria-hidden="true">

        <!-- Letterhead -->
        <header class="ps-head">
          <div class="ps-band"></div>
          <div class="ps-head-row">
            <div class="ps-brand">
              <span class="ps-logo">{{ brandInitials }}</span>
              <div>
                <p class="ps-brand-name">{{ BUSINESS_NAME }}</p>
                <p class="ps-brand-tag">{{ BUSINESS_TAGLINE }}</p>
              </div>
            </div>
            <dl class="ps-meta">
              <div><dt>Report no.</dt><dd>{{ reportRef }}</dd></div>
              <div><dt>Period</dt><dd>{{ periodLabel }}</dd></div>
              <div><dt>Generated</dt><dd>{{ printGeneratedAt }}</dd></div>
              <div><dt>Currency</dt><dd>Philippine Peso (₱)</dd></div>
            </dl>
          </div>
          <div class="ps-title-row">
            <div>
              <p class="ps-kicker">Sales &amp; inventory report</p>
              <h1 class="ps-title">{{ reportTypeLabel }}</h1>
            </div>
            <div class="ps-title-right">
              <p class="ps-period">{{ periodLabel }}</p>
              <span class="ps-chip" :class="isCurrentPeriod ? 'ps-chip--live' : 'ps-chip--closed'">{{ isCurrentPeriod ? 'In progress' : 'Closed period' }}</span>
            </div>
          </div>
        </header>

        <!-- 01 Executive summary -->
        <section class="ps-section">
          <h2 class="ps-h2"><span class="ps-num">01</span>Executive summary</h2>
          <p class="ps-lead">{{ execSummary }}</p>

          <div class="ps-hero">
            <div v-for="k in headlineKpis" :key="k.key" class="ps-hero-kpi" :class="`ps-kpi--${k.tone}`">
              <p class="ps-kpi-label">{{ k.label }}</p>
              <p class="ps-hero-value">{{ k.value }}</p>
              <p class="ps-kpi-sub">{{ k.sub }}</p>
            </div>
          </div>

          <div class="ps-kpis">
            <div v-for="k in detailKpis" :key="k.key" class="ps-kpi" :class="`ps-kpi--${k.tone}`">
              <p class="ps-kpi-label">{{ k.label }}</p>
              <p class="ps-kpi-value" :class="{ 'ps-kpi-value--text': k.text }">{{ k.value }}</p>
              <p class="ps-kpi-sub">{{ k.sub }}</p>
            </div>
          </div>

          <p v-if="trendPlain" class="ps-callout" :class="`ps-callout--${salesTrend.direction}`">
            <b>Sales trend</b> {{ trendPlain }}
          </p>
        </section>

        <!-- 02 Trend chart -->
        <section class="ps-section ps-section--keep">
          <h2 class="ps-h2"><span class="ps-num">02</span>{{ seriesWord }} sales and profit</h2>
          <div v-if="printChartImg && chartRows.length">
            <div class="ps-legend">
              <span><i class="ps-dot ps-dot--orange"></i>Sales</span>
              <span><i class="ps-dot ps-dot--green"></i>Profit</span>
            </div>
            <img :src="printChartImg" class="ps-chart" alt="Sales and profit trend chart" />
          </div>
          <p v-else class="ps-empty">No sales recorded for this period.</p>
        </section>

        <!-- 03 Top selling items -->
        <section class="ps-section">
          <h2 class="ps-h2"><span class="ps-num">03</span>Top selling items <small>ranked by {{ rankedByText }}</small></h2>
          <table v-if="rankedTopItems.length" class="ps-table">
            <thead>
              <tr>
                <th class="c-rank">#</th>
                <th>Product</th>
                <th>Category</th>
                <th class="num">Qty</th>
                <th class="num">Avg. price</th>
                <th class="num">Sales</th>
                <th class="num">Profit</th>
                <th class="c-share">Share</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="item in printTop" :key="rowKey(item)">
                <td class="c-rank"><span class="ps-rank" :class="{ 'ps-rank--lead': item.rank === 1 }">{{ item.rank }}</span></td>
                <td class="ps-strong">{{ item.ProductName }}</td>
                <td>{{ item.CategoryName || '—' }}</td>
                <td class="num">{{ formatNumber(item.total_quantity) }}</td>
                <td class="num">₱{{ price(avgPrice(item)) }}</td>
                <td class="num ps-strong">₱{{ price(item.total_sales) }}</td>
                <td class="num" :class="item.total_profit >= 0 ? 'ps-pos' : 'ps-neg'">₱{{ price(item.total_profit) }}</td>
                <td class="c-share">
                  <span class="ps-share">
                    <span class="ps-share-bar"><i :class="{ 'ps-share-bar--lead': item.rank === 1 }" :style="{ width: item.barPct + '%' }"></i></span>
                    <b>{{ item.sharePct }}%</b>
                  </span>
                </td>
              </tr>
              <tr v-if="printTopRest" class="ps-row--rest">
                <td></td>
                <td colspan="2">+ {{ printTopRest.count }} other {{ printTopRest.count === 1 ? 'product' : 'products' }}</td>
                <td class="num">{{ formatNumber(printTopRest.qty) }}</td>
                <td></td>
                <td class="num">₱{{ price(printTopRest.sales) }}</td>
                <td class="num">₱{{ price(printTopRest.profit) }}</td>
                <td></td>
              </tr>
            </tbody>
            <tfoot>
              <tr>
                <td></td>
                <td colspan="2">Total</td>
                <td class="num">{{ formatNumber(topTotals.qty) }}</td>
                <td></td>
                <td class="num">₱{{ price(topTotals.sales) }}</td>
                <td class="num">₱{{ price(topTotals.profit) }}</td>
                <td></td>
              </tr>
            </tfoot>
          </table>
          <p v-else class="ps-empty">No sales recorded for this period.</p>
        </section>

        <!-- 04 Breakdown -->
        <section class="ps-section">
          <h2 class="ps-h2"><span class="ps-num">04</span>{{ seriesWord }} breakdown <small>periods with sales only</small></h2>
          <table v-if="breakdownRows.length" class="ps-table">
            <thead>
              <tr>
                <th>{{ bucketWord }}</th>
                <th class="num">Sales</th>
                <th class="num">Profit</th>
                <th class="num">Margin</th>
                <th class="num">% of period sales</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="row in breakdownRows" :key="row.date">
                <td class="ps-strong">{{ formatPointTitle(row.date) }}</td>
                <td class="num">₱{{ price(row.total) }}</td>
                <td class="num">₱{{ price(row.profit) }}</td>
                <td class="num" :class="row.profit >= 0 ? 'ps-pos' : 'ps-neg'">{{ rowMargin(row) }}%</td>
                <td class="num">{{ rowShare(row) }}%</td>
              </tr>
            </tbody>
            <tfoot>
              <tr>
                <td>Total</td>
                <td class="num">₱{{ price(salesTotal) }}</td>
                <td class="num">₱{{ price(profitTotal) }}</td>
                <td class="num">{{ profitMarginPct }}%</td>
                <td class="num">100%</td>
              </tr>
            </tfoot>
          </table>
          <p v-else class="ps-empty">No sales recorded for this period.</p>
        </section>

        <!-- 05 Customers, services and workers -->
        <section class="ps-section">
          <h2 class="ps-h2"><span class="ps-num">05</span>Customers, services and workers <small>top 10 each</small></h2>

          <table v-if="printPeople.customers.length" class="ps-table">
            <thead>
              <tr><th>Customer</th><th class="num">Visits</th><th class="num">Shop sales</th></tr>
            </thead>
            <tbody>
              <tr v-for="c in printPeople.customers" :key="c.id">
                <td class="ps-strong">{{ c.name }}</td>
                <td class="num">{{ c.visits }}</td>
                <td class="num">₱{{ price(c.total_spent) }}</td>
              </tr>
              <tr v-if="walkIn.visits" class="ps-row--rest">
                <td>Walk-in (no name)</td>
                <td class="num">{{ walkIn.visits }}</td>
                <td class="num">₱{{ price(walkIn.total) }}</td>
              </tr>
            </tbody>
          </table>
          <p v-else class="ps-empty">No customers recorded for this period.</p>

          <table v-if="printPeople.services.length" class="ps-table" style="margin-top: 10px">
            <thead>
              <tr><th>Service</th><th class="num">Jobs</th><th class="num">Charged</th><th class="num">Shop kept</th><th class="num">Worker pay</th></tr>
            </thead>
            <tbody>
              <tr v-for="s in printPeople.services" :key="s.name">
                <td class="ps-strong">{{ s.name }}</td>
                <td class="num">{{ s.jobs }}</td>
                <td class="num">₱{{ price(s.charged) }}</td>
                <td class="num ps-pos">₱{{ price(s.shop_share) }}</td>
                <td class="num">₱{{ price(s.worker_pay) }}</td>
              </tr>
            </tbody>
          </table>

          <table v-if="printPeople.workers.length" class="ps-table" style="margin-top: 10px">
            <thead>
              <tr><th>Worker</th><th class="num">Jobs</th><th class="num">Charged</th><th class="num">Shop kept</th><th class="num">Worker pay</th></tr>
            </thead>
            <tbody>
              <tr v-for="w in printPeople.workers" :key="w.name">
                <td class="ps-strong">{{ w.name }}</td>
                <td class="num">{{ w.jobs }}</td>
                <td class="num">₱{{ price(w.charged) }}</td>
                <td class="num ps-pos">₱{{ price(w.shop_share) }}</td>
                <td class="num">₱{{ price(w.worker_pay) }}</td>
              </tr>
            </tbody>
          </table>
        </section>

        <!-- 06 Inventory -->
        <section class="ps-section ps-section--keep">
          <h2 class="ps-h2"><span class="ps-num">06</span>Inventory snapshot <small>current stock, not period-based</small></h2>
          <p v-if="stockAlert" class="ps-callout ps-callout--alert"><b>Action needed</b> {{ stockAlert }}</p>
          <div class="ps-inv">
            <div
              v-for="box in inventorySummary"
              :key="invKey(box) || box.label"
              class="ps-inv-box"
              :class="invTone(box) ? `ps-inv-box--${invTone(box)}` : ''"
            >
              <p>{{ box.label }}</p>
              <strong>{{ formatNumber(box.value) }}</strong>
            </div>
          </div>
          <div v-if="stockCoverage" class="ps-cover">
            <div class="ps-cover-head">
              <span>{{ formatNumber(stockCoverage.active) }} of {{ formatNumber(stockCoverage.total) }} items well stocked</span>
              <strong>{{ stockCoverage.pct }}%</strong>
            </div>
            <div class="ps-cover-track"><i :style="{ width: stockCoverage.pct + '%' }"></i></div>
          </div>
        </section>

        <!-- 07 Notes & sign-off -->
        <section class="ps-section ps-section--keep">
          <h2 class="ps-h2"><span class="ps-num">07</span>Notes &amp; approval</h2>
          <ul class="ps-notes">
            <li><b>Sales</b> are the shop's share: customer payments less the worker's pass-through pay on extra services.</li>
            <li><b>Profit</b> uses the price and cost recorded at the time of each sale, plus the shop's share of extra services.</li>
            <li><b>Inventory</b> is a snapshot of current stock and is not affected by the selected period.</li>
            <li v-if="isCurrentPeriod"><b>Partial figures.</b> This period is still in progress, so totals may change.</li>
          </ul>
          <div class="ps-sign">
            <div><span></span><p>Prepared by</p></div>
            <div><span></span><p>Reviewed by</p></div>
            <div><span></span><p>Date</p></div>
          </div>
        </section>

        <footer class="ps-end">
          <span>{{ BUSINESS_NAME }} · {{ reportTypeLabel }} · {{ periodLabel }} · Ref. {{ reportRef }}</span>
          <span>Generated {{ printGeneratedAt }}</span>
        </footer>
      </div>

      <!-- SHARED TOOLTIP: one floating card reused by every bar, heat cell, slice and stat.
           Appears on hover (desktop), on tap (touch) and on keyboard focus, placed neatly
           above the element it describes. (The trend line chart keeps its own Chart.js tooltip.) -->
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
// Module-level (executed once): uniquely namespaced plugin id so it can't
// collide with another chart plugin elsewhere in the app. Wrapped in
// try/catch so a decorative overlay can never break the chart render loop.
const reportsCrosshairPlugin = {
  id: 'reportsCrosshair',
  afterDraw(chart) {
    try {
      const active = typeof chart.getActiveElements === 'function' ? chart.getActiveElements() : []
      if (!active || !active.length) return
      const { ctx, chartArea } = chart
      const x = active[0].element.x
      ctx.save()
      ctx.beginPath()
      ctx.setLineDash([4, 4])
      ctx.lineWidth = 1
      ctx.strokeStyle = 'rgba(148,163,184,0.55)'
      ctx.moveTo(x, chartArea.top)
      ctx.lineTo(x, chartArea.bottom)
      ctx.stroke()
      ctx.restore()
    } catch (e) {
      /* no-op */
    }
  },
}

export default { name: 'ReportsView' }
</script>

<script setup>
import { ref, reactive, computed, nextTick, onMounted, onBeforeUnmount } from 'vue'
import { RouterLink } from 'vue-router'
import Layout from '@/components/Layout.vue'
import Chart from 'chart.js/auto'
import api from '@/api/axios'

/* ════════════════════════════════════════════════════════════
   BRANDING  (shown on the printout, Copy and CSV)
════════════════════════════════════════════════════════════ */
const BUSINESS_NAME    = 'Sheem Steel'
const BUSINESS_TAGLINE = 'POS & Inventory'

/* ════════════════════════════════════════════════════════════
   HELPERS
════════════════════════════════════════════════════════════ */
function num(v) {
  const n = Number(v)
  return Number.isFinite(n) ? n : 0
}
const price = (v) => num(v).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 })
const peso = (v) => '₱' + price(v)
const formatNumber = (n) => Math.round(num(n)).toLocaleString('en-US')
const compact = (v) => Intl.NumberFormat('en', { notation: 'compact', maximumFractionDigits: 1 }).format(num(v))
const round2 = (v) => Math.round(num(v) * 100) / 100

const pad = (n) => String(n).padStart(2, '0')
const toDayStr = (d) => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`
const toMonthStr = (d) => `${d.getFullYear()}-${pad(d.getMonth() + 1)}`

// "₱12,345.00" -> 12345 ; plain numbers pass straight through.
function parseDisplayNumber(v) {
  if (typeof v === 'number') return v
  const n = Number(String(v ?? '').replace(/[^\d.-]/g, ''))
  return Number.isFinite(n) ? n : 0
}

const prefersReducedMotion = () =>
  typeof window !== 'undefined' && window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches

// Phones / small tablets in portrait. Used by the chart so axis labels stay short.
const isNarrowViewport = () => typeof window !== 'undefined' && window.innerWidth < 700

const formatStamp = (d = new Date()) => d.toLocaleString('en-PH', { dateStyle: 'medium', timeStyle: 'short' })

// 'YYYY-MM-DD' shifted by n days -> 'YYYY-MM-DD'
function shiftDayStr(dayStr, n) {
  const d = new Date(`${dayStr}T00:00:00`)
  d.setDate(d.getDate() + n)
  return toDayStr(d)
}
// Whole days from a to b (b - a), both 'YYYY-MM-DD'.
function dayDiff(a, b) {
  return Math.round((new Date(`${b}T00:00:00`) - new Date(`${a}T00:00:00`)) / 86400000)
}
// Weeks run Sunday → Saturday. weekStr is the Sunday.
const weekEndStr = (weekStr) => shiftDayStr(weekStr, 6)

// Month helpers (function declarations so they are available everywhere, including early setup code).
// A "month index" is year * 12 + (month - 1).
function monthIdxOf(ym) {
  const [y, m] = String(ym).split('-').map(Number)
  return y * 12 + (m - 1)
}
function idxFirst(i) { return `${Math.floor(i / 12)}-${pad((i % 12) + 1)}-01` }
function idxLast(i)  { return toDayStr(new Date(Math.floor(i / 12), (i % 12) + 1, 0)) }
function lastDayOfMonth(ym) {
  const [y, m] = String(ym).split('-').map(Number)
  return toDayStr(new Date(y, m, 0))
}

// "Nov 8 – 14, 2026" / "Oct 25 – Nov 1, 2026" / "Dec 28, 2026 – Jan 3, 2027" / "Nov 8, 2026" (single day)
function formatDateSpan(startStr, endStr) {
  const s = new Date(`${startStr}T00:00:00`)
  const e = new Date(`${endStr}T00:00:00`)
  const mon = (d) => d.toLocaleDateString('en-US', { month: 'short' })
  if (startStr === endStr) {
    return `${mon(s)} ${s.getDate()}, ${s.getFullYear()}`
  }
  if (s.getFullYear() !== e.getFullYear()) {
    return `${mon(s)} ${s.getDate()}, ${s.getFullYear()} – ${mon(e)} ${e.getDate()}, ${e.getFullYear()}`
  }
  if (s.getMonth() !== e.getMonth()) {
    return `${mon(s)} ${s.getDate()} – ${mon(e)} ${e.getDate()}, ${e.getFullYear()}`
  }
  return `${mon(s)} ${s.getDate()} – ${e.getDate()}, ${e.getFullYear()}`
}
const formatWeekRange = (weekStr) => formatDateSpan(weekStr, weekEndStr(weekStr))

// "Nov 8, 2026" (used by the range picker's From / To boxes)
const formatShortDate = (dayStr) =>
  new Date(`${dayStr}T00:00:00`).toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' })

// "Nov 2026" (used by the range-of-months picker's From / To boxes)
const formatMonthKey = (ym) =>
  new Date(`${ym}-01T00:00:00`).toLocaleDateString('en-US', { month: 'short', year: 'numeric' })

/* ════════════════════════════════════════════════════════════
   PERIOD STATE
   The top bar picks a UNIT (Day / Week / Month / Year). Inside the
   calendar dropdown a toggle then picks ONE of that unit or a RANGE of
   them (Day, Week and Month can be a range).
   Internally a range is always loaded through the existing 'range' report mode
   (start + end days), so mode is 'day' | 'week' | 'month' | 'year' | 'range'
   and rangeUnit remembers which unit the range is made of.
════════════════════════════════════════════════════════════ */
const MODES = [
  { key: 'day',   label: 'Day' },
  { key: 'month', label: 'Month' },
  { key: 'year',  label: 'Year' },
]

const today             = new Date()
const currentDayValue   = toDayStr(today)    // 'YYYY-MM-DD'
const currentWeekValue  = toDayStr(weekStartOf(currentDayValue)) // Sunday of this week
const currentMonthValue = toMonthStr(today)  // 'YYYY-MM'
const currentYear       = today.getFullYear()
const yearOptions       = Array.from({ length: 12 }, (_, i) => currentYear - i) // newest first, 12 = a clean 3 × 4 grid
const minYear           = yearOptions[yearOptions.length - 1]

/* Range limits: the earliest pickable day and the longest allowed range
   (keeps the chart, heatmap and print sheet readable). */
const MIN_DATE        = `${minYear}-01-01`
const MAX_RANGE_DAYS  = 366
const MAX_RANGE_WEEKS = 52
const MAX_RANGE_MONTHS = 12
const MAX_RANGE_YEARS  = yearOptions.length // every year the picker offers

function presetSpan(key) {
  const t = currentDayValue
  switch (key) {
    case 'last7':     return { start: shiftDayStr(t, -6),  end: t }
    case 'last30':    return { start: shiftDayStr(t, -29), end: t }
    case 'last90':    return { start: shiftDayStr(t, -89), end: t }
    case 'thisMonth': return { start: `${currentMonthValue}-01`, end: t }
    case 'lastMonth': {
      const s = new Date(today.getFullYear(), today.getMonth() - 1, 1)
      const e = new Date(today.getFullYear(), today.getMonth(), 0)
      return { start: toDayStr(s), end: toDayStr(e) }
    }
    case 'ytd':       return { start: `${currentYear}-01-01`, end: t }
    default: {
      // 'w4' / 'w12' …: the last N weeks (the current week counts as one)
      const wm = String(key).match(/^w(\d+)$/)
      if (wm) return { start: shiftDayStr(currentWeekValue, -(Number(wm[1]) - 1) * 7), end: t }
      // 'm3' / 'm12' …: the last N months (the current month counts as one)
      const mm = String(key).match(/^m(\d+)$/)
      if (mm) return { start: idxFirst(today.getFullYear() * 12 + today.getMonth() - (Number(mm[1]) - 1)), end: t }
      return { start: shiftDayStr(t, -29), end: t }
    }
  }
}

const mode          = ref('month')
const selectedDay   = ref(currentDayValue)
const selectedWeek  = ref(currentWeekValue) // Sunday of the selected week
const selectedMonth = ref(currentMonthValue)
const selectedYear  = ref(currentYear)
// Range mode: inclusive start / end days, 'YYYY-MM-DD'. Starts as the last 30 days.
const rangeStart    = ref(presetSpan('last30').start)
const rangeEnd      = ref(presetSpan('last30').end)
// What a range is made of: days, weeks or months (only used while mode is 'range').
const rangeUnit     = ref('day')
// A range made of whole years (loaded one year at a time and merged, see fetchYearRange).
const isYearRange   = computed(() => mode.value === 'range' && rangeUnit.value === 'year')

const periodLabel      = ref('')
const printGeneratedAt = ref('')
const lastUpdated      = ref('')

const rangeDays = computed(() => Math.max(1, dayDiff(rangeStart.value, rangeEnd.value) + 1))
const rangeWeeksCount  = computed(() => Math.max(1, Math.ceil(rangeDays.value / 7)))
const rangeMonthsCount = computed(() => monthIdxOf(rangeEnd.value.slice(0, 7)) - monthIdxOf(rangeStart.value.slice(0, 7)) + 1)
const rangeYearsCount  = computed(() => Number(rangeEnd.value.slice(0, 4)) - Number(rangeStart.value.slice(0, 4)) + 1)

// The unit the person is working in, whether it is one of them or a range of them.
const activeUnit = computed(() => (mode.value === 'range' ? rangeUnit.value : mode.value))
const singleBtnLabel = computed(() => `One ${activeUnit.value}`)
const rangeBtnLabel  = computed(() => `Range of ${activeUnit.value}s`)

// "30 days" / "4 weeks" / "3 months": how far the ‹ › buttons move a range.
const rangeStepText = computed(() => {
  if (rangeUnit.value === 'year')  return `${rangeYearsCount.value} ${rangeYearsCount.value === 1 ? 'year' : 'years'}`
  if (rangeUnit.value === 'month') return `${rangeMonthsCount.value} ${rangeMonthsCount.value === 1 ? 'month' : 'months'}`
  if (rangeUnit.value === 'week')  return `${rangeWeeksCount.value} ${rangeWeeksCount.value === 1 ? 'week' : 'weeks'}`
  return `${rangeDays.value} ${rangeDays.value === 1 ? 'day' : 'days'}`
})
const rangeLimitText = computed(() => {
  if (rangeUnit.value === 'year')  return `Up to ${MAX_RANGE_YEARS} years`
  if (rangeUnit.value === 'month') return `Up to ${MAX_RANGE_MONTHS} months`
  if (rangeUnit.value === 'week')  return `Up to ${MAX_RANGE_WEEKS} weeks`
  return `Up to ${MAX_RANGE_DAYS} days`
})

// A range of years reads like a single year: monthly buckets, "Best month", and so on.
const wordKey         = computed(() => (isYearRange.value ? 'year' : mode.value))
const modeNoun        = computed(() => ({ day: 'day', week: 'week', month: 'month', year: 'year', range: 'range' }[mode.value]))
const currentLabel    = computed(() => ({ day: 'Today', week: 'This week', month: 'This month', year: 'This year', range: 'Last 30 days' }[mode.value]))
const seriesWord      = computed(() => ({ day: 'Hourly', week: 'Daily', month: 'Daily', year: 'Monthly', range: 'Daily' }[wordKey.value]))
const bucketWord      = computed(() => ({ day: 'Hour', week: 'Day', month: 'Day', year: 'Month', range: 'Day' }[wordKey.value]))
const peakWord        = computed(() => ({ day: 'Peak hour', week: 'Best day', month: 'Best day', year: 'Best month', range: 'Best day' }[wordKey.value]))
const reportTypeLabel = computed(() => ({ day: 'Daily Sales Report', week: 'Weekly Sales Report', month: 'Monthly Sales Report', year: 'Annual Sales Report', range: 'Date Range Sales Report' }[mode.value]))

const canGoNext = computed(() => {
  if (mode.value === 'year')  return selectedYear.value < currentYear
  if (mode.value === 'month') return !!selectedMonth.value && selectedMonth.value < currentMonthValue
  if (mode.value === 'week')  return !!selectedWeek.value && selectedWeek.value < currentWeekValue
  if (mode.value === 'range') return !!rangeEnd.value && rangeEnd.value < currentDayValue
  return !!selectedDay.value && selectedDay.value < currentDayValue
})
const canGoPrev = computed(() => {
  if (mode.value === 'year')  return selectedYear.value > minYear
  if (mode.value === 'month') return !!selectedMonth.value
  if (mode.value === 'week')  return !!selectedWeek.value && selectedWeek.value > `${minYear}-01-01`
  if (mode.value === 'range') return !!rangeStart.value && rangeStart.value > MIN_DATE
  return !!selectedDay.value
})
// For Range this means "the range reaches today", so it is still in progress.
const isCurrentPeriod = computed(() => !canGoNext.value)

/* Slides a range by its own size, in its own unit (days / whole weeks / whole months).
   delta -1 = the range right before (used for the trend comparison), +1 = the next one.
   With clamp = true the result is kept between MIN_DATE and today (used by the ‹ › buttons). */
function rangeShifted(delta, clamp) {
  if (!delta) return { start: rangeStart.value, end: rangeEnd.value }
  const unit = rangeUnit.value

  if (unit === 'year') {
    const n = rangeYearsCount.value
    let endY = Number(rangeEnd.value.slice(0, 4)) + delta * n
    if (endY > currentYear) endY = currentYear
    let startY = endY - (n - 1)
    if (clamp && startY < minYear) {
      startY = minYear
      endY = Math.min(startY + (n - 1), currentYear)
    }
    let end = `${endY}-12-31`
    if (end > currentDayValue) end = currentDayValue
    return { start: `${startY}-01-01`, end }
  }

  if (unit === 'month') {
    const n = rangeMonthsCount.value
    const curIdx = today.getFullYear() * 12 + today.getMonth()
    let endIdx = monthIdxOf(rangeEnd.value.slice(0, 7)) + delta * n
    if (endIdx > curIdx) endIdx = curIdx
    let startIdx = endIdx - (n - 1)
    if (clamp && startIdx < minYear * 12) {
      startIdx = minYear * 12
      endIdx = Math.min(startIdx + (n - 1), curIdx)
    }
    let end = idxLast(endIdx)
    if (end > currentDayValue) end = currentDayValue
    return { start: idxFirst(startIdx), end }
  }

  if (unit === 'week') {
    const n = rangeWeeksCount.value
    let start = shiftDayStr(rangeStart.value, delta * n * 7)
    if (clamp && shiftDayStr(start, (n - 1) * 7) > currentWeekValue) start = shiftDayStr(currentWeekValue, -(n - 1) * 7)
    if (clamp && start < MIN_DATE) start = toDayStr(weekStartOf(MIN_DATE))
    let end = shiftDayStr(start, n * 7 - 1)
    if (end > currentDayValue) end = currentDayValue
    return { start, end }
  }

  const len = rangeDays.value
  let start = shiftDayStr(rangeStart.value, delta * len)
  let end = shiftDayStr(rangeEnd.value, delta * len)
  if (clamp) {
    if (end > currentDayValue) { end = currentDayValue; start = shiftDayStr(end, -(len - 1)) }
    if (start < MIN_DATE) { start = MIN_DATE; end = shiftDayStr(start, len - 1) }
  }
  return { start, end }
}

// "Nov 2026" / "Jan – Mar 2026" / "Oct 2025 – Feb 2026" for months, otherwise the normal date span.
function formatRangeLabel(s, e) {
  if (rangeUnit.value === 'year') {
    const a = s.slice(0, 4)
    const b = e.slice(0, 4)
    return a === b ? a : `${a} – ${b}`
  }
  if (rangeUnit.value === 'month') {
    const a = new Date(`${s}T00:00:00`)
    const b = new Date(`${e}T00:00:00`)
    if (s.slice(0, 7) === e.slice(0, 7)) return a.toLocaleDateString('en-US', { month: 'long', year: 'numeric' })
    const m = (d) => d.toLocaleDateString('en-US', { month: 'short' })
    if (a.getFullYear() === b.getFullYear()) return `${m(a)} – ${m(b)} ${b.getFullYear()}`
    return `${m(a)} ${a.getFullYear()} – ${m(b)} ${b.getFullYear()}`
  }
  return formatDateSpan(s, e)
}

// Request params + a human label for the selected period (offset 0) or the
// one right before it (offset -1), whichever mode is active.
// Range mode compares against the range of the same size (days / weeks / months) right before it.
function periodParams(offset = 0) {
  if (mode.value === 'year') {
    const y = selectedYear.value + offset
    return { params: { mode: 'year', year: y }, label: String(y) }
  }
  if (mode.value === 'month') {
    const [yy, mm] = selectedMonth.value.split('-').map(Number)
    const d = new Date(yy, mm - 1 + offset, 1)
    return {
      params: { mode: 'month', year: d.getFullYear(), month: d.getMonth() + 1 },
      label: d.toLocaleDateString('en-US', { month: 'long', year: 'numeric' }),
    }
  }
  if (mode.value === 'week') {
    const start = shiftDayStr(selectedWeek.value, offset * 7)
    return {
      params: { mode: 'week', start, end: weekEndStr(start) },
      label: formatWeekRange(start),
    }
  }
  if (mode.value === 'range') {
    const { start, end } = rangeShifted(offset, false)
    return {
      params: { mode: 'range', start, end },
      label: formatRangeLabel(start, end),
    }
  }
  const d = new Date(`${selectedDay.value}T00:00:00`)
  d.setDate(d.getDate() + offset)
  return {
    params: { mode: 'day', date: toDayStr(d) },
    label: d.toLocaleDateString('en-US', { month: 'short', day: 'numeric' }),
  }
}

// The start / end days a mode currently covers (end never goes past today).
// Used to carry the person's period over when they switch to Range.
function spanOf(m) {
  let start
  let end
  if (m === 'year') {
    start = `${selectedYear.value}-01-01`
    end = `${selectedYear.value}-12-31`
  } else if (m === 'month') {
    const [yy, mm] = selectedMonth.value.split('-').map(Number)
    start = `${yy}-${pad(mm)}-01`
    end = toDayStr(new Date(yy, mm, 0))
  } else if (m === 'week') {
    start = selectedWeek.value
    end = weekEndStr(start)
  } else {
    // A single day is a poor range, so Day → Range shows the 7 days ending that day.
    end = selectedDay.value
    start = shiftDayStr(end, -6)
  }
  if (end > currentDayValue) end = currentDayValue
  if (start > end) start = end
  return { start, end }
}

// Keeps the pickers pointing at the same moment in time when the
// person switches Day / Week / Month / Year / Range, instead of jumping back to "now".
function syncPickers(from) {
  if (from === 'day' && selectedDay.value) {
    selectedMonth.value = selectedDay.value.slice(0, 7)
    selectedYear.value  = Number(selectedDay.value.slice(0, 4))
    selectedWeek.value  = toDayStr(weekStartOf(selectedDay.value))
  } else if (from === 'week' && selectedWeek.value) {
    // Today if the week is the current one, otherwise the week's first day.
    selectedDay.value   = selectedWeek.value === currentWeekValue ? currentDayValue : selectedWeek.value
    selectedMonth.value = selectedDay.value.slice(0, 7)
    selectedYear.value  = Number(selectedDay.value.slice(0, 4))
  } else if (from === 'month' && selectedMonth.value) {
    selectedYear.value = Number(selectedMonth.value.slice(0, 4))
    selectedDay.value  = selectedMonth.value === currentMonthValue ? currentDayValue : `${selectedMonth.value}-01`
    selectedWeek.value = toDayStr(weekStartOf(selectedDay.value))
  } else if (from === 'year') {
    const y = selectedYear.value
    selectedMonth.value = y === currentYear ? currentMonthValue : `${y}-01`
    selectedDay.value   = y === currentYear ? currentDayValue   : `${y}-01-01`
    selectedWeek.value  = toDayStr(weekStartOf(selectedDay.value))
  } else if (from === 'range' && rangeEnd.value) {
    // Leaving Range: land on the range's last day so the person stays in the same moment.
    selectedDay.value   = rangeEnd.value
    selectedMonth.value = rangeEnd.value.slice(0, 7)
    selectedYear.value  = Number(rangeEnd.value.slice(0, 4))
    selectedWeek.value  = toDayStr(weekStartOf(rangeEnd.value))
  }
}

/* keepPicker = true is used by the One / Range switch inside the dropdown:
   the dropdown stays open and re-opens on the right grid, so the person can
   pick the dates straight away. */
async function setMode(next, keepPicker = false) {
  if (mode.value === next) return
  if (!keepPicker) closePicker()
  if (next === 'range') {
    const span = spanOf(mode.value)
    rangeStart.value = span.start
    rangeEnd.value = span.end
  }
  syncPickers(mode.value)
  mode.value = next
  if (keepPicker && pickerOpen.value) initPickerView()
  await loadReports()
}

/* Unit buttons (Day / Week / Month / Year).
   While a range is showing, Day / Week / Month keep it a range and only change what it is made of.
   Year has no range, so it goes back to one single year. */
async function setUnit(u) {
  if (activeUnit.value === u) return
  if (mode.value === 'range') return setRangeUnit(u)
  return setMode(u)
}

/* One / Range toggle (lives inside the dropdown). */
async function setSpan(kind, keepPicker = false) {
  if (kind === 'range') {
    if (mode.value === 'range') return
    rangeUnit.value = mode.value
    await setMode('range', keepPicker)
    return
  }
  if (mode.value !== 'range') return
  await setMode(rangeUnit.value, keepPicker)
}

// Re-cuts the current range so it starts / ends on whole weeks or whole months.
async function setRangeUnit(u) {
  if (rangeUnit.value === u) return
  closePicker()
  rangeUnit.value = u
  let s = rangeStart.value
  let e = rangeEnd.value
  if (u === 'week') {
    s = toDayStr(weekStartOf(s))
    e = weekEndStr(toDayStr(weekStartOf(e)))
  } else if (u === 'month') {
    s = `${s.slice(0, 7)}-01`
    e = lastDayOfMonth(e.slice(0, 7))
  } else if (u === 'year') {
    s = `${s.slice(0, 4)}-01-01`
    e = `${e.slice(0, 4)}-12-31`
  }
  if (e > currentDayValue) e = currentDayValue
  // Too long after snapping? Fall back to a sensible default for that unit.
  if (u !== 'year' && dayDiff(s, e) + 1 > MAX_RANGE_DAYS) {
    const fallback = presetSpan(u === 'week' ? 'w26' : u === 'month' ? 'm12' : 'last30')
    s = fallback.start
    e = fallback.end
  }
  rangeStart.value = s
  rangeEnd.value = e
  await loadReports()
}

async function shiftPeriod(delta) {
  if (delta > 0 && !canGoNext.value) return
  if (delta < 0 && !canGoPrev.value) return

  if (mode.value === 'year') {
    selectedYear.value += delta
  } else if (mode.value === 'month') {
    const [yy, mm] = selectedMonth.value.split('-').map(Number)
    selectedMonth.value = toMonthStr(new Date(yy, mm - 1 + delta, 1))
  } else if (mode.value === 'week') {
    selectedWeek.value = shiftDayStr(selectedWeek.value, delta * 7)
  } else if (mode.value === 'range') {
    // Slide the whole range by its own size (days, weeks or months), keeping it the same size.
    const r = rangeShifted(delta, true)
    rangeStart.value = r.start
    rangeEnd.value = r.end
  } else {
    const d = new Date(`${selectedDay.value}T00:00:00`)
    d.setDate(d.getDate() + delta)
    selectedDay.value = toDayStr(d)
  }
  await loadReports()
}

async function goCurrent() {
  selectedDay.value   = currentDayValue
  selectedWeek.value  = currentWeekValue
  selectedMonth.value = currentMonthValue
  selectedYear.value  = currentYear
  const r = presetSpan('last30')
  rangeStart.value = r.start
  rangeEnd.value = r.end
  await loadReports()
}

/* ════════════════════════════════════════════════════════════
   STICKY PERIOD BAR: stick to the very top of the scroll area
   The app shell's scrolling container has its own top padding, and a sticky
   element stops *inside* that padding, which leaves a strip of page content
   visible above the bar. We measure that padding and offset the bar by the
   same amount (a negative `top`) so it sits flush against the top edge.
════════════════════════════════════════════════════════════ */
const periodBar = ref(null)
const stickyTop = ref(0)

function findScrollParent(el) {
  let node = el ? el.parentElement : null
  while (node && node !== document.body && node !== document.documentElement) {
    const { overflowY } = getComputedStyle(node)
    if (/(auto|scroll|overlay)/.test(overflowY)) return node
    node = node.parentElement
  }
  return null
}

function updateStickyTop() {
  const scroller = findScrollParent(periodBar.value)
  if (!scroller) { stickyTop.value = 0; return }
  const cs = getComputedStyle(scroller)
  stickyTop.value = -(parseFloat(cs.paddingTop) || 0)
}

/* ════════════════════════════════════════════════════════════
   CALENDAR PICKER  (custom popover: days → months → years)
   Day mode picks a day. Week mode shows the same day grid, and
   clicking any day selects the whole week (Sun – Sat) it belongs to.
   Range of days: tap a start day, then an end day.
   Range of weeks: tap any day of the first week, then any day of the last week.
   Range of months: the months grid, tap a start month, then an end month.
   (Tapping an earlier one second just swaps them.) The range is applied on
   the second tap. On phones it opens as a bottom sheet (CSS only).
   The One / Range switch and the quick ranges are part of this dropdown.
════════════════════════════════════════════════════════════ */
const PK_WEEKDAYS = ['Su', 'Mo', 'Tu', 'We', 'Th', 'Fr', 'Sa']
const MONTH_NAMES = Array.from({ length: 12 }, (_, i) => new Date(2000, i, 1).toLocaleDateString('en-US', { month: 'long' }))
const MONTH_SHORT = Array.from({ length: 12 }, (_, i) => new Date(2000, i, 1).toLocaleDateString('en-US', { month: 'short' }))

const pickerOpen    = ref(false)
const pickerView    = ref('months') // 'days' | 'months' | 'years'
const browseYear    = ref(currentYear)
const browseMonth   = ref(today.getMonth()) // 0-11
const pickerRoot    = ref(null)
const pickerTrigger = ref(null)

// Range mode: first tap (waiting for the end) and the cell under the cursor for the live preview.
// Holds 'YYYY-MM-DD' for days / weeks and 'YYYY-MM' for months.
const pkDraftStart = ref(null)
const pkHoverKey   = ref(null)

// Day, Week and a range of days / weeks all drill down to a day grid. A range of months uses the months grid.
const pickerDaysMode = computed(() =>
  mode.value === 'day' || mode.value === 'week' || (mode.value === 'range' && rangeUnit.value !== 'month' && rangeUnit.value !== 'year')
)
const rangeOfMonths = computed(() => mode.value === 'range' && rangeUnit.value === 'month')
const rangeOfYears  = computed(() => mode.value === 'range' && rangeUnit.value === 'year')

// Show the From / To boxes only on the grid where the range is actually picked.
const showRangeHead = computed(() =>
  mode.value === 'range' && (
    rangeUnit.value === 'month' ? pickerView.value === 'months'
    : rangeUnit.value === 'year' ? pickerView.value === 'years'
    : pickerView.value === 'days'
  )
)
const pkHintText = computed(() => {
  const draft = !!pkDraftStart.value
  if (rangeUnit.value === 'year')  return draft ? 'Now tap the end year.' : 'Tap a start year, then an end year.'
  if (rangeUnit.value === 'week')  return draft ? 'Now tap any day in the last week.' : 'Tap any day in the first week, then any day in the last week.'
  if (rangeUnit.value === 'month') return draft ? 'Now tap the end month.' : 'Tap a start month, then an end month.'
  return draft ? 'Now tap the end date.' : 'Tap a start date, then an end date.'
})

const pickerLabel = computed(() => {
  if (mode.value === 'year') return String(selectedYear.value)
  if (mode.value === 'month') {
    const [y, m] = (selectedMonth.value || currentMonthValue).split('-').map(Number)
    return `${MONTH_NAMES[m - 1]} ${y}`
  }
  if (mode.value === 'week') return formatWeekRange(selectedWeek.value || currentWeekValue)
  if (mode.value === 'range') return formatRangeLabel(rangeStart.value, rangeEnd.value)
  const d = new Date(`${selectedDay.value || currentDayValue}T00:00:00`)
  return d.toLocaleDateString('en-US', { month: 'long', day: 'numeric', year: 'numeric' })
})

// True when `key` is too far from the first tap to stay within the range limit.
function pkFar(a, b) {
  if (rangeUnit.value === 'year') return Math.abs(Number(a) - Number(b)) >= MAX_RANGE_YEARS
  if (rangeUnit.value === 'month') return Math.abs(monthIdxOf(a) - monthIdxOf(b)) >= MAX_RANGE_MONTHS
  if (rangeUnit.value === 'week') {
    return Math.abs(dayDiff(toDayStr(weekStartOf(a)), toDayStr(weekStartOf(b)))) + 7 > MAX_RANGE_WEEKS * 7
  }
  return Math.abs(dayDiff(a, b)) >= MAX_RANGE_DAYS
}

// Text for a From / To box: a day, the first / last day of a week, or a month.
// Key kept while picking: 'YYYY' for years, 'YYYY-MM' for months, 'YYYY-MM-DD' otherwise.
function pkKeyOf(dayStr) {
  if (rangeUnit.value === 'year') return dayStr.slice(0, 4)
  if (rangeUnit.value === 'month') return dayStr.slice(0, 7)
  return dayStr
}
function pkFmtFrom(key) {
  if (rangeUnit.value === 'year') return key.slice(0, 4)
  if (rangeUnit.value === 'month') return formatMonthKey(key.slice(0, 7))
  if (rangeUnit.value === 'week') return formatShortDate(toDayStr(weekStartOf(key)))
  return formatShortDate(key)
}
function pkFmtTo(key) {
  if (rangeUnit.value === 'year') return key.slice(0, 4)
  if (rangeUnit.value === 'month') return formatMonthKey(key.slice(0, 7))
  if (rangeUnit.value === 'week') {
    const e = weekEndStr(toDayStr(weekStartOf(key)))
    return formatShortDate(e > currentDayValue ? currentDayValue : e)
  }
  return formatShortDate(key)
}

const pkRangeFrom = computed(() => pkFmtFrom(pkDraftStart.value || pkKeyOf(rangeStart.value)))
const pkRangeTo = computed(() => {
  if (!pkDraftStart.value) return pkFmtTo(pkKeyOf(rangeEnd.value))
  const h = pkHoverKey.value
  const distinct = rangeUnit.value === 'day' ? h !== pkDraftStart.value : true
  return h && distinct && !pkFar(pkDraftStart.value, h) ? pkFmtTo(h) : 'Pick end date'
})

// Sets the grid (days / months / years) the dropdown opens on for the current mode.
// Also used when the One / Range switch changes the mode while the dropdown is open.
function initPickerView() {
  tipClose()
  pkDraftStart.value = null
  pkHoverKey.value = null
  if (pickerDaysMode.value) {
    const src =
      mode.value === 'week' ? (selectedWeek.value || currentWeekValue)
      : mode.value === 'range' ? (rangeEnd.value || currentDayValue)
      : (selectedDay.value || currentDayValue)
    const [y, m] = src.split('-').map(Number)
    browseYear.value = y
    browseMonth.value = m - 1
    pickerView.value = 'days'
  } else if (rangeOfYears.value) {
    // A range of years: open on the years grid.
    browseYear.value = Number(rangeEnd.value.slice(0, 4))
    pickerView.value = 'years'
  } else if (mode.value === 'month' || mode.value === 'range') {
    // Single month, or a range of months: open on the months grid.
    const src = mode.value === 'range' ? (rangeEnd.value || currentDayValue) : (selectedMonth.value || currentMonthValue)
    browseYear.value = Number(src.slice(0, 4))
    pickerView.value = 'months'
  } else {
    browseYear.value = selectedYear.value
    pickerView.value = 'years'
  }
}
function openPicker() {
  initPickerView()
  pickerOpen.value = true
}
function closePicker(refocus = false) {
  if (!pickerOpen.value) return
  pickerOpen.value = false
  pkDraftStart.value = null
  pkHoverKey.value = null
  if (refocus) nextTick(() => pickerTrigger.value && pickerTrigger.value.focus())
}
function togglePicker() { pickerOpen.value ? closePicker() : openPicker() }

function onDocPointer(e) {
  if (pickerOpen.value && pickerRoot.value && !pickerRoot.value.contains(e.target)) {
    pickerOpen.value = false
    pkDraftStart.value = null
    pkHoverKey.value = null
  }
  // Tooltip: tapping anywhere that isn't a tooltip target closes it.
  const t = e.target
  if (!(t && t.closest && t.closest('[data-dash-tip]'))) tipClose()
}
function onDocKey(e) {
  if (e.key === 'Escape') {
    tipClose()
    if (pickerOpen.value) closePicker(true)
  }
}
function onDocScroll() { tipClose() }

const pkTitle = computed(() => {
  if (pickerView.value === 'days')   return `${MONTH_NAMES[browseMonth.value]} ${browseYear.value}`
  if (pickerView.value === 'months') return String(browseYear.value)
  return `${minYear} – ${currentYear}`
})
const pkCanPrev = computed(() => {
  if (pickerView.value === 'days')   return browseYear.value * 12 + browseMonth.value > minYear * 12
  if (pickerView.value === 'months') return browseYear.value > minYear
  return false
})
const pkCanNext = computed(() => {
  if (pickerView.value === 'days')   return browseYear.value * 12 + browseMonth.value < currentYear * 12 + today.getMonth()
  if (pickerView.value === 'months') return browseYear.value < currentYear
  return false
})
function pkShift(delta) {
  if (delta < 0 && !pkCanPrev.value) return
  if (delta > 0 && !pkCanNext.value) return
  if (pickerView.value === 'days') {
    const d = new Date(browseYear.value, browseMonth.value + delta, 1)
    browseYear.value = d.getFullYear()
    browseMonth.value = d.getMonth()
  } else if (pickerView.value === 'months') {
    browseYear.value += delta
  }
}
// Clicking the title zooms out: days → months → years.
function pkUp() {
  if (pickerView.value === 'days') pickerView.value = 'months'
  else if (pickerView.value === 'months') pickerView.value = 'years'
}

// Day grid hover (range of days / weeks).
function pkHover(key) {
  if (mode.value !== 'range' || rangeUnit.value === 'month' || !pkDraftStart.value) return
  pkHoverKey.value = key
}
// Months grid hover (range of months only).
function pkHoverMonth(key) {
  if (!rangeOfMonths.value || !pkDraftStart.value) return
  pkHoverKey.value = key
}
// Years grid hover (range of years only).
function pkHoverYear(y) {
  if (!rangeOfYears.value || !pkDraftStart.value) return
  pkHoverKey.value = y === null || y === undefined ? null : String(y)
}

const pkDayCells = computed(() => {
  const y = browseYear.value
  const m = browseMonth.value
  const count = new Date(y, m + 1, 0).getDate()
  const lead = new Date(y, m, 1).getDay()
  const out = Array(lead).fill(null)
  const rangeMode = mode.value === 'range'
  const weekRange = rangeMode && rangeUnit.value === 'week'
  const weekMode = mode.value === 'week' || weekRange
  const wkStart = selectedWeek.value
  const wkEnd = wkStart ? weekEndStr(wkStart) : ''

  // Range mode: the band to paint. While waiting for the end it follows the cursor.
  // For a range of weeks the band always covers whole Sun – Sat weeks.
  let ra = ''
  let rb = ''
  if (rangeMode) {
    let a
    let b
    if (pkDraftStart.value) {
      const x = pkDraftStart.value
      const h = pkHoverKey.value || x
      a = h < x ? h : x
      b = h < x ? x : h
    } else {
      a = rangeStart.value
      b = rangeEnd.value
    }
    if (weekRange) {
      ra = toDayStr(weekStartOf(a))
      rb = weekEndStr(toDayStr(weekStartOf(b)))
    } else {
      ra = a
      rb = b
    }
  }

  for (let d = 1; d <= count; d++) {
    const key = `${y}-${pad(m + 1)}-${pad(d)}`
    const isEdge = rangeMode && (key === ra || key === rb)
    out.push({
      key, d,
      title: new Date(y, m, d).toLocaleDateString('en-US', { weekday: 'long', month: 'long', day: 'numeric', year: 'numeric' }),
      // Week mode: any day of the current week is still pickable (it selects the current week).
      future: weekMode ? toDayStr(weekStartOf(key)) > currentWeekValue : key > currentDayValue,
      // Range mode: days that would make the range longer than the limit.
      tooFar: rangeMode && !!pkDraftStart.value && pkFar(pkDraftStart.value, key),
      today: key === currentDayValue,
      selected: rangeMode
        ? (weekRange ? key >= ra && key <= rb : isEdge)
        : mode.value === 'week' ? (key >= wkStart && key <= wkEnd) : (mode.value === 'day' && key === selectedDay.value),
      inRange: rangeMode && !weekRange && key > ra && key < rb,
      edge: rangeMode && !weekRange && ra !== rb ? (key === ra ? 'start' : key === rb ? 'end' : '') : '',
    })
  }
  return out
})
const pkMonthCells = computed(() => {
  // Range of months: paint the band between the two end months (follows the cursor after the first tap).
  let ra = ''
  let rb = ''
  if (rangeOfMonths.value) {
    if (pkDraftStart.value) {
      const x = pkDraftStart.value
      const h = pkHoverKey.value || x
      ra = h < x ? h : x
      rb = h < x ? x : h
    } else {
      ra = rangeStart.value.slice(0, 7)
      rb = rangeEnd.value.slice(0, 7)
    }
  }
  return MONTH_SHORT.map((label, m) => {
    const key = `${browseYear.value}-${pad(m + 1)}`
    const selected =
      mode.value === 'month' ? key === selectedMonth.value
      : mode.value === 'day' ? (selectedDay.value || '').startsWith(key)
      : mode.value === 'week' ? (selectedWeek.value || '').startsWith(key)
      : mode.value === 'range'
        ? (rangeOfMonths.value ? key === ra || key === rb : (key >= (rangeStart.value || '').slice(0, 7) && key <= (rangeEnd.value || '').slice(0, 7)))
      : false
    return {
      key, m, label,
      title: `${MONTH_NAMES[m]} ${browseYear.value}`,
      future: key > currentMonthValue,
      tooFar: rangeOfMonths.value && !!pkDraftStart.value && pkFar(pkDraftStart.value, key),
      today: key === currentMonthValue,
      selected,
      inRange: rangeOfMonths.value && key > ra && key < rb,
      edge: rangeOfMonths.value && ra !== rb ? (key === ra ? 'start' : key === rb ? 'end' : '') : '',
    }
  })
})
const pkYearCells = computed(() => {
  // Range of years: paint the band between the two end years (follows the cursor after the first tap).
  let ra = 0
  let rb = 0
  if (rangeOfYears.value) {
    if (pkDraftStart.value) {
      const x = Number(pkDraftStart.value)
      const h = Number(pkHoverKey.value || x)
      ra = Math.min(h, x)
      rb = Math.max(h, x)
    } else {
      ra = Number(rangeStart.value.slice(0, 4))
      rb = Number(rangeEnd.value.slice(0, 4))
    }
  }
  return [...yearOptions].reverse().map((y) => ({
    y,
    today: y === currentYear,
    selected: rangeOfYears.value ? y === ra || y === rb : mode.value === 'year' ? y === selectedYear.value : y === browseYear.value,
    inRange: rangeOfYears.value && y > ra && y < rb,
    edge: rangeOfYears.value && ra !== rb ? (y === ra ? 'start' : y === rb ? 'end' : '') : '',
    tooFar: rangeOfYears.value && !!pkDraftStart.value && pkFar(pkDraftStart.value, String(y)),
  }))
})

async function pkPickDay(key) {
  if (mode.value === 'range') {
    // First tap = start, second tap = end (earlier one second just swaps them).
    if (!pkDraftStart.value) {
      pkDraftStart.value = key
      pkHoverKey.value = key
      return
    }
    const a = pkDraftStart.value
    if (rangeUnit.value === 'week') {
      // Whole weeks: from the first week's Sunday to the last week's Saturday (never past today).
      const w1 = toDayStr(weekStartOf(a))
      const w2 = toDayStr(weekStartOf(key))
      const lo = w1 < w2 ? w1 : w2
      const hi = w1 < w2 ? w2 : w1
      let e = weekEndStr(hi)
      if (e > currentDayValue) e = currentDayValue
      rangeStart.value = lo
      rangeEnd.value = e
    } else {
      rangeStart.value = key < a ? key : a
      rangeEnd.value = key < a ? a : key
    }
    closePicker(true)
    await loadReports()
    return
  }
  if (mode.value === 'week') selectedWeek.value = toDayStr(weekStartOf(key))
  else selectedDay.value = key
  closePicker(true)
  await loadReports()
}
async function pkPickMonth(m) {
  if (rangeOfMonths.value) {
    // First tap = start month, second tap = end month: whole months, never past today.
    const key = `${browseYear.value}-${pad(m + 1)}`
    if (!pkDraftStart.value) {
      pkDraftStart.value = key
      pkHoverKey.value = key
      return
    }
    const a = pkDraftStart.value
    const lo = key < a ? key : a
    const hi = key < a ? a : key
    let e = lastDayOfMonth(hi)
    if (e > currentDayValue) e = currentDayValue
    rangeStart.value = `${lo}-01`
    rangeEnd.value = e
    closePicker(true)
    await loadReports()
    return
  }
  if (pickerDaysMode.value) {
    // Day / Week / range of days or weeks: choosing a month just opens its days.
    browseMonth.value = m
    pickerView.value = 'days'
    return
  }
  selectedMonth.value = `${browseYear.value}-${pad(m + 1)}`
  closePicker(true)
  await loadReports()
}
async function pkPickYear(y) {
  if (rangeOfYears.value) {
    // First tap = start year, second tap = end year: whole years, never past today.
    const key = String(y)
    if (!pkDraftStart.value) {
      pkDraftStart.value = key
      pkHoverKey.value = key
      return
    }
    const a = Number(pkDraftStart.value)
    const lo = Math.min(a, y)
    const hi = Math.max(a, y)
    let e = `${hi}-12-31`
    if (e > currentDayValue) e = currentDayValue
    rangeStart.value = `${lo}-01-01`
    rangeEnd.value = e
    closePicker(true)
    await loadReports()
    return
  }
  if (mode.value === 'year') {
    selectedYear.value = y
    closePicker(true)
    await loadReports()
    return
  }
  // Day / Week / Month / Range mode: choosing a year opens its months.
  browseYear.value = y
  if (pickerDaysMode.value && y === currentYear && browseMonth.value > today.getMonth()) browseMonth.value = today.getMonth()
  pickerView.value = 'months'
}
async function pkGoCurrent() {
  closePicker(true)
  await goCurrent()
}

/* ════════════════════════════════════════════════════════════
   REPORT DATA
════════════════════════════════════════════════════════════ */
const loading   = ref(false)
const loadError = ref('')

// Raw API copies — used verbatim by Copy / CSV.
const salesActivityRaw = ref([
  { label: 'Sales',        value: '₱0.00' },
  { label: 'Items sold',   value: 0 },
  { label: 'Transactions', value: 0 },
  { label: 'Profit',       value: '₱0.00' },
])
const inventorySummary = ref([
  { key: 'quantity', label: 'Quantity in Hand',   value: 0 },
  { key: 'low',      label: 'Low Stock Items',    value: 0 },
  { key: 'out',      label: 'Out of Stock Items', value: 0 },
  { key: 'total',    label: 'Total Items',        value: 0 },
  { key: 'active',   label: 'Active Items',       value: 0 },
])

const topSellingItems      = ref([])
const monthlySales         = ref([])
const monthlyProfitSeries  = ref([])
const salesTotal           = ref(0)
const profitTotal          = ref(0)
const itemsSold            = ref(0)
const txCount              = ref(0)

const previousTotal   = ref(null) // null = no comparison available
const comparisonLabel = ref('')

/* ── People and services (customers · services · workers) ── */
const topCustomers = ref([])                    // [{ id, name, visits, total_spent, last_visit }]
const walkIn       = ref({ visits: 0, total: 0 }) // sales with no customer attached
const topServices  = ref([])                    // [{ name, jobs, charged, shop_share, worker_pay }]
const topWorkers   = ref([])                    // same shape as services
const peopleTab    = ref('customers')           // 'customers' | 'services' | 'workers'
const showAllPeople = ref(false)
const PEOPLE_PREVIEW = 5

// All rows for the active tab, bar widths relative to the biggest one.
const peopleAllRows = computed(() => {
  let rows
  if (peopleTab.value === 'customers') {
    const total = num(salesTotal.value)
    rows = topCustomers.value.map((c, i) => ({
      key: 'c' + c.id,
      rank: i + 1,
      name: c.name,
      value: c.total_spent,
      visits: c.visits,
      last: c.last_visit,
      avg: c.visits ? c.total_spent / c.visits : 0,
      share: total ? (c.total_spent / total) * 100 : 0,
      sub: `${c.visits} ${c.visits === 1 ? 'visit' : 'visits'} · last ${c.last_visit}`,
    }))
  } else {
    const list = peopleTab.value === 'services' ? topServices.value : topWorkers.value
    const totalCharged = list.reduce((a, s) => a + s.charged, 0)
    rows = list.map((s, i) => ({
      key: peopleTab.value + ':' + s.name,
      rank: i + 1,
      name: s.name,
      value: s.charged,
      jobs: s.jobs,
      kept: s.shop_share,
      paid: s.worker_pay,
      avg: s.jobs ? s.charged / s.jobs : 0,
      share: totalCharged ? (s.charged / totalCharged) * 100 : 0,
      sub: `${s.jobs} ${s.jobs === 1 ? 'job' : 'jobs'}`,
    }))
  }
  const max = Math.max(...rows.map((r) => r.value), 1)
  return rows.map((r) => ({ ...r, pct: (r.value / max) * 100 }))
})
const peopleRows = computed(() =>
  showAllPeople.value ? peopleAllRows.value : peopleAllRows.value.slice(0, PEOPLE_PREVIEW)
)

// One plain sentence that says what the list means.
const peopleTakeaway = computed(() => {
  const rows = peopleAllRows.value
  if (!rows.length) return ''
  if (peopleTab.value === 'customers') {
    const top = topCustomers.value.slice(0, 5).reduce((a, c) => a + c.total_spent, 0)
    const share = num(salesTotal.value) ? Math.min(100, (top / num(salesTotal.value)) * 100).toFixed(0) : '0'
    const n = Math.min(5, rows.length)
    return `Your top ${n} ${n === 1 ? 'customer' : 'customers'} made ${share}% of your sales.`
  }
  const first = rows[0]
  if (peopleTab.value === 'services') return `${first.name} brings in the most: ${peso(first.value)} from ${first.sub}.`
  return `${first.name} did the most work: ${first.sub}, earning the shop ${peso(first.kept)}.`
})

// Hover / tap details for one row of the active tab.
function peopleTip(r) {
  if (!r) return { title: '' }
  if (peopleTab.value === 'customers') {
    return {
      title: r.name,
      color: '#EA580C',
      rows: [
        { k: 'Rank', v: '#' + r.rank },
        { k: 'Shop sales', v: peso(r.value) },
        { k: 'Visits', v: formatNumber(r.visits) },
        { k: 'Average per visit', v: peso(r.avg) },
        { k: 'Share of all sales', v: r.share.toFixed(1) + '%' },
        { k: 'Last visit', v: r.last },
      ],
    }
  }
  const isService = peopleTab.value === 'services'
  return {
    title: r.name,
    rows: [
      { k: 'Rank', v: '#' + r.rank },
      { k: 'Jobs', v: formatNumber(r.jobs) },
      { k: 'Charged to customers', v: peso(r.value) },
      { k: 'Shop kept', v: peso(r.kept), tone: 'good' },
      { k: isService ? 'Paid to workers' : 'Worker pay', v: peso(r.paid) },
      { k: 'Average per job', v: peso(r.avg) },
      { k: isService ? 'Share of service income' : 'Share of all jobs', v: r.share.toFixed(1) + '%' },
    ],
    note: 'Worker pay is passed on to the worker, so it is not shop income.',
  }
}

function setPeopleTab(tab) {
  if (peopleTab.value === tab) return
  peopleTab.value = tab
  showAllPeople.value = false
  animateBarsIn()
}

// Top 10 of each, used by the printout.
const printPeople = computed(() => ({
  customers: topCustomers.value.slice(0, 10),
  services:  topServices.value.slice(0, 10),
  workers:   topWorkers.value.slice(0, 10),
}))

// Animated "counting" numbers for the summary cards.
const animated = reactive({ sales: 0, profit: 0, items: 0, tx: 0 })
let animFrame   = 0
let animTargets = null

function animateTo(targets, duration = 700) {
  cancelAnimationFrame(animFrame)
  animTargets = { ...targets }

  if (prefersReducedMotion()) {
    Object.assign(animated, animTargets)
    return
  }

  const from  = { ...animated }
  const start = performance.now()
  const tick = (now) => {
    const p = Math.min((now - start) / duration, 1)
    if (p >= 1) {
      Object.assign(animated, animTargets)
      return
    }
    const e = 1 - Math.pow(1 - p, 3)
    for (const k of Object.keys(animTargets)) {
      animated[k] = from[k] + (animTargets[k] - from[k]) * e
    }
    animFrame = requestAnimationFrame(tick)
  }
  animFrame = requestAnimationFrame(tick)
}

// Jump straight to the final values (used before printing).
function snapAnimation() {
  cancelAnimationFrame(animFrame)
  if (animTargets) Object.assign(animated, animTargets)
}

/* ── Derived KPIs ── */
const avgTransaction = computed(() => (txCount.value ? num(salesTotal.value) / txCount.value : 0))
const basketSize = computed(() =>
  txCount.value ? (itemsSold.value / txCount.value).toFixed(1).replace(/\.0$/, '') : '0'
)

const profitMarginPct = computed(() => {
  const total = num(salesTotal.value)
  return total ? ((num(profitTotal.value) / total) * 100).toFixed(1) : '0.0'
})
const marginBarPct = computed(() => Math.min(100, Math.max(0, Number(profitMarginPct.value))))

const salesTrend = computed(() => {
  if (previousTotal.value === null) return { direction: 'flat', percent: '0.0', text: '', available: false, isNew: false }
  const prev = num(previousTotal.value)
  const current = num(salesTotal.value)
  // Nothing to compare against: a % change would be meaningless.
  if (!prev) {
    return current > 0
      ? { direction: 'up', percent: null, text: 'New', available: true, isNew: true }
      : { direction: 'flat', percent: '0.0', text: '0.0%', available: true, isNew: false }
  }
  const change = ((current - prev) / prev) * 100
  if (!Number.isFinite(change)) return { direction: 'flat', percent: '0.0', text: '0.0%', available: true, isNew: false }
  const percent = Math.abs(change).toFixed(1)
  return {
    direction: change > 0.5 ? 'up' : change < -0.5 ? 'down' : 'flat',
    percent,
    text: `${percent}%`,
    available: true,
    isNew: false,
  }
})
const trendIcon = computed(() =>
  salesTrend.value.direction === 'up' ? 'fa-solid fa-arrow-trend-up'
  : salesTrend.value.direction === 'down' ? 'fa-solid fa-arrow-trend-down'
  : 'fa-solid fa-minus'
)
// Plain-text trend for Copy / CSV / Print.
const trendPlain = computed(() => {
  const t = salesTrend.value
  if (!t.available) return ''
  if (t.isNew) return `New sales (none recorded in ${comparisonLabel.value})`
  const sym = t.direction === 'up' ? '▲' : t.direction === 'down' ? '▼' : '▬'
  return `${sym} ${t.percent}% vs ${comparisonLabel.value}`
})

// Sales + profit + transactions merged by bucket (hour / day / month).
const chartRows = computed(() => {
  const profitMap = {}
  monthlyProfitSeries.value.forEach((p) => { profitMap[p.date] = num(p.profit ?? p.total) })
  return monthlySales.value
    .map((s) => ({
      date: s.date,
      total: num(s.total),
      profit: profitMap[s.date] ?? num(s.profit),
      tx: num(s.transactions),
    }))
    .sort((a, b) => String(a.date).localeCompare(String(b.date)))
})
// Only buckets that actually had activity (keeps printed/copied tables tidy).
const breakdownRows = computed(() => chartRows.value.filter((r) => r.total || r.profit))
const rowMargin = (r) => (r.total ? ((r.profit / r.total) * 100).toFixed(1) : '0.0')
const rowShare  = (r) => (num(salesTotal.value) ? ((r.total / num(salesTotal.value)) * 100).toFixed(1) : '0.0')

// Highest-selling bucket: peak hour / best day / best month.
const peak = computed(() => {
  let best = null
  for (const r of chartRows.value) {
    if (r.total > 0 && (!best || r.total > best.total)) best = r
  }
  return best ? { label: formatPointLabel(best.date), title: formatPointTitle(best.date), total: best.total, profit: best.profit } : null
})

// Best seller by sales amount (independent of the metric toggle).
const bestSeller = computed(() => {
  const list = topSellingItems.value.map((i) => ({
    ...i, total_sales: num(i.total_sales), total_quantity: num(i.total_quantity),
  }))
  if (!list.length) return null
  const top = list.reduce((a, b) => (b.total_sales > a.total_sales ? b : a))
  if (top.total_sales <= 0) return null
  const total = num(salesTotal.value)
  const sharePct = total ? Math.min(100, (top.total_sales / total) * 100).toFixed(1) : '0.0'
  return { ...top, sharePct }
})

const secondaryStats = computed(() => {
  const hasTx = txCount.value > 0
  const p = peak.value
  const b = bestSeller.value
  return [
    {
      key: 'items', label: 'Items sold', icon: 'fa-box-open', tone: 'violet',
      value: formatNumber(animated.items),
      sub: hasTx ? `${basketSize.value} items per transaction` : 'No transactions yet',
    },
    {
      key: 'tx', label: 'Transactions', icon: 'fa-receipt', tone: 'blue',
      value: formatNumber(animated.tx),
      sub: hasTx ? `${peso(avgTransaction.value)} average sale` : 'No transactions yet',
    },
    {
      key: 'peak', label: peakWord.value, tone: 'orange', text: true,
      icon: mode.value === 'day' ? 'fa-clock' : 'fa-fire',
      value: p ? p.label : '—',
      sub: p ? `${peso(p.total)} in sales` : 'No sales yet',
    },
    {
      key: 'best', label: 'Best seller', icon: 'fa-trophy', tone: 'green', text: true,
      value: b ? b.ProductName : '—',
      sub: b ? `${formatNumber(b.total_quantity)} units · ${b.sharePct}% of sales` : 'No sales yet',
    },
  ]
})

// Eight tiles for the printed "Key performance indicators" block.
const printKpis = computed(() => {
  const p = peak.value
  const b = bestSeller.value
  return [
    { key: 'sales',  label: 'Total sales',            value: peso(salesTotal.value),   sub: 'Gross sales for the period', tone: 'orange' },
    { key: 'profit', label: 'Profit',                 value: peso(profitTotal.value),  sub: `${profitMarginPct.value}% of sales`, tone: 'green' },
    { key: 'margin', label: 'Profit margin',          value: `${profitMarginPct.value}%`, sub: 'Profit ÷ total sales', tone: 'teal' },
    { key: 'avg',    label: 'Avg. per transaction',   value: peso(avgTransaction.value), sub: `${basketSize.value} items per transaction`, tone: 'amber' },
    { key: 'items',  label: 'Items sold',             value: formatNumber(itemsSold.value), sub: 'Units across all sales', tone: 'violet' },
    { key: 'tx',     label: 'Transactions',           value: formatNumber(txCount.value),   sub: 'Completed sales', tone: 'blue' },
    { key: 'peak',   label: peakWord.value,           value: p ? p.label : '—', sub: p ? `${peso(p.total)} in sales` : 'No sales yet', tone: 'rose', text: true },
    { key: 'best',   label: 'Best seller',            value: b ? b.ProductName : '—', sub: b ? `${formatNumber(b.total_quantity)} units · ${b.sharePct}% of sales` : 'No sales yet', tone: 'cyan', text: true },
  ]
})

/* ── Inventory card (same low / out rules as the Home dashboard) ── */
const INV_KEY_BY_LABEL = {
  'Quantity in Hand': 'quantity',
  'Low Stock Items': 'low',
  'Out of Stock Items': 'out',
  'Total Items': 'total',
  'Active Items': 'active',
}
const INVENTORY_ICONS = {
  quantity: 'fa-boxes-stacked',
  low: 'fa-triangle-exclamation',
  out: 'fa-circle-xmark',
  total: 'fa-tags',
  active: 'fa-circle-check',
}
const invKey = (box) => box.key || INV_KEY_BY_LABEL[box.label] || ''
const inventoryIcon = (box) => INVENTORY_ICONS[invKey(box)] || 'fa-box'

// 'warn' = low (above zero but at / under the reorder level), 'alert' = out (zero). Only when there is something to flag.
const invTone = (box) => {
  const k = invKey(box)
  if (k === 'low' && num(box.value) > 0) return 'warn'
  if (k === 'out' && num(box.value) > 0) return 'alert'
  return ''
}
const invHint = (box) => {
  const k = invKey(box)
  if (k === 'low') return num(box.value) > 0 ? 'Reorder soon' : 'Nothing running low'
  if (k === 'out') return num(box.value) > 0 ? 'Restock now' : 'All available'
  return ''
}
// Same destinations as the Home dashboard tiles.
const invLink = (box) => {
  const k = invKey(box)
  if (k === 'quantity') return { name: 'products' }
  if (k === 'low' && num(box.value) > 0) return { name: 'products', query: { stockFilter: 'low' } }
  if (k === 'out' && num(box.value) > 0) return { name: 'products', query: { stockFilter: 'out' } }
  return null
}
// One v-bind object for an inventory row: the router link (when it has one) + the hover/tap tooltip.
const invProps = (box) =>
  Object.assign({}, invLink(box) ? { to: invLink(box) } : {}, tipBind(() => invTip(box), { tap: false }))

const stockCoverage = computed(() => {
  const total  = inventorySummary.value.find((b) => invKey(b) === 'total')
  const active = inventorySummary.value.find((b) => invKey(b) === 'active')
  if (!total || !active || !num(total.value)) return null
  const pct = Math.min(100, Math.round((num(active.value) / num(total.value)) * 100))
  return { total: num(total.value), active: num(active.value), pct }
})

/* ── Product ranking (feeds the print table, Copy, CSV and the sales mix) ──
   topMetric: 'sales' | 'profit' | 'qty' */
const topMetric = ref('sales')
const barsReady = ref(false)

const rowKey = (item) => item.ProductID ?? item.ProductName

const rankedTopItems = computed(() => {
  const metric  = topMetric.value
  const valueOf = (i) => (metric === 'sales' ? i.total_sales : metric === 'profit' ? i.total_profit : i.total_quantity)

  const items = topSellingItems.value
    .map((i) => ({
      ...i,
      total_sales: num(i.total_sales),
      total_quantity: num(i.total_quantity),
      total_profit: num(i.total_profit),
    }))
    .sort((a, b) => valueOf(b) - valueOf(a))

  const maxVal   = Math.max(...items.map(valueOf), 1)
  // Only positive values count toward the total so a loss-making product can't distort the shares.
  const totalVal = items.reduce((s, i) => s + Math.max(valueOf(i), 0), 0) || 1

  return items.map((i, idx) => ({
    ...i,
    rank: idx + 1,
    barPct: Math.max((valueOf(i) / maxVal) * 100, 2),
    sharePct: ((Math.max(valueOf(i), 0) / totalVal) * 100).toFixed(1),
  }))
})
const topTotals = computed(() => ({
  qty:    rankedTopItems.value.reduce((s, i) => s + i.total_quantity, 0),
  sales:  rankedTopItems.value.reduce((s, i) => s + i.total_sales, 0),
  profit: rankedTopItems.value.reduce((s, i) => s + i.total_profit, 0),
}))

const avgPrice = (item) => (item && item.total_quantity ? item.total_sales / item.total_quantity : 0)

// Words for the active product metric (card subtitle, donut centre, print / copy / CSV headings).
const mixNoun       = computed(() => ({ sales: 'sales', qty: 'units sold', profit: 'profit' }[topMetric.value]))
const mixTotalLabel = computed(() => ({ sales: 'Total sales', qty: 'Units sold', profit: 'Total profit' }[topMetric.value]))
const rankedByText  = computed(() => ({ sales: 'sales amount', qty: 'units sold', profit: 'profit' }[topMetric.value]))

/* ── Print-only helpers ── */
const PRINT_TOP_LIMIT = 15
const brandInitials = BUSINESS_NAME.split(/\s+/).map((w) => w[0]).join('').slice(0, 2).toUpperCase()

// Document reference, e.g. SR-M-202611 / SR-W-20261108 / SR-D-20261108 / SR-Y-2026 / SR-R-20261101-20261124
const reportRef = computed(() => {
  const code = { day: 'D', week: 'W', month: 'M', year: 'Y', range: 'R' }[mode.value]
  const key =
    mode.value === 'year' ? String(selectedYear.value)
    : mode.value === 'month' ? String(selectedMonth.value || '').replace('-', '')
    : mode.value === 'week' ? String(selectedWeek.value || '').replace(/-/g, '')
    : mode.value === 'range' ? `${String(rangeStart.value || '').replace(/-/g, '')}-${String(rangeEnd.value || '').replace(/-/g, '')}`
    : String(selectedDay.value || '').replace(/-/g, '')
  return `SR-${code}-${key}`
})

const headlineKpis = computed(() => printKpis.value.slice(0, 3))
const detailKpis   = computed(() => printKpis.value.slice(3))

// Long product lists are capped on paper; the rest collapse into one row (totals still cover everything).
const printTop = computed(() => rankedTopItems.value.slice(0, PRINT_TOP_LIMIT))
const printTopRest = computed(() => {
  const rest = rankedTopItems.value.slice(PRINT_TOP_LIMIT)
  if (!rest.length) return null
  return {
    count: rest.length,
    qty: rest.reduce((a, i) => a + i.total_quantity, 0),
    sales: rest.reduce((a, i) => a + i.total_sales, 0),
    profit: rest.reduce((a, i) => a + i.total_profit, 0),
  }
})

const stockAlert = computed(() => {
  const low = num(inventorySummary.value.find((b) => invKey(b) === 'low')?.value)
  const out = num(inventorySummary.value.find((b) => invKey(b) === 'out')?.value)
  const plural = (n) => (n === 1 ? 'item is' : 'items are')
  if (out > 0 && low > 0) return `${formatNumber(out)} ${plural(out)} out of stock and ${formatNumber(low)} more ${low === 1 ? 'is' : 'are'} running low. Restock and reorder soon.`
  if (out > 0) return `${formatNumber(out)} ${plural(out)} out of stock. Restock as soon as possible.`
  if (low > 0) return `${formatNumber(low)} ${plural(low)} running low. Reorder soon to avoid running out.`
  return ''
})

// A short, plain-English paragraph that opens the report.
const execSummary = computed(() => {
  const label = periodLabel.value || 'the selected period'
  if (!txCount.value && !num(salesTotal.value)) {
    return `No sales were recorded for ${label}.${isCurrentPeriod.value ? ' This period is still in progress.' : ''}`
  }
  const parts = [
    `For ${label}, the shop recorded ${peso(salesTotal.value)} in sales across ${formatNumber(txCount.value)} ${txCount.value === 1 ? 'transaction' : 'transactions'} (${formatNumber(itemsSold.value)} items sold), earning ${peso(profitTotal.value)} in profit at a ${profitMarginPct.value}% margin.`,
  ]
  const t = salesTrend.value
  if (t.available && !t.isNew && t.direction !== 'flat') {
    parts.push(`Sales were ${t.direction === 'up' ? 'up' : 'down'} ${t.percent}% compared with ${comparisonLabel.value}.`)
  } else if (t.available && t.isNew) {
    parts.push(`There were no sales in ${comparisonLabel.value} to compare against.`)
  } else if (t.available) {
    parts.push(`Sales were level with ${comparisonLabel.value}.`)
  }
  if (peak.value) parts.push(`${peakWord.value}: ${peak.value.title} (${peso(peak.value.total)}).`)
  if (bestSeller.value) parts.push(`Top product: ${bestSeller.value.ProductName}, ${bestSeller.value.sharePct}% of sales.`)
  if (isCurrentPeriod.value) parts.push('Figures are partial because the period is still in progress.')
  return parts.join(' ')
})

// Bars start at 0 width and grow to their real width on the next paint.
function animateBarsIn() {
  barsReady.value = false
  nextTick(() => requestAnimationFrame(() => { barsReady.value = true }))
}

/* ════════════════════════════════════════════════════════════
   WHERE SALES COME FROM  (donut + full product list)
   The donut shows the top MIX_SLICES products plus one grey
   "Other" slice. The list beside it shows MIX_PREVIEW products and
   expands (scrollable) to every product in the period.
   Measured by sales, profit or units (topMetric).
════════════════════════════════════════════════════════════ */
const MIX_SLICES  = 7
const MIX_PREVIEW = 8
const MIX_PALETTE = ['#EA580C', '#6366F1', '#10B981', '#3B82F6', '#F59E0B', '#EC4899', '#14B8A6']
const MIX_OTHER   = '#94A3B8'

const mixSel      = ref(null) // index in mixList
const hoverSlice  = ref(null) // index in mixDonut
const hoverRow    = ref(null) // index in mixList
const showAllMix  = ref(false)

// Owner's share of extra services (API: service_sales). null = the API didn't send it.
const serviceSales = ref(null)
// Owner's share of extra services counted as profit (API: service_profit).
const serviceProfit = ref(0)

const mixBase = computed(() => {
  const m = topMetric.value
  const items = rankedTopItems.value
  if (m === 'qty') return items.reduce((a, i) => a + i.total_quantity, 0)
  if (m === 'profit') {
    return items.reduce((a, i) => a + Math.max(i.total_profit, 0), 0) + Math.max(num(serviceProfit.value), 0)
  }
  const sum = items.reduce((a, i) => a + i.total_sales, 0)
  return Math.max(num(salesTotal.value), sum + num(serviceSales.value))
})

const mixList = computed(() => {
  const byQty = topMetric.value === 'qty'
  const byProfit = topMetric.value === 'profit'
  const base  = mixBase.value || 1
  const valueOf = (i) => (byQty ? i.total_quantity : byProfit ? i.total_profit : i.total_sales)

  const rows = rankedTopItems.value
    .filter((i) => valueOf(i) > 0)
    .map((i, idx) => ({
      key: String(rowKey(i)),
      name: i.ProductName,
      category: i.CategoryName || '',
      sales: i.total_sales,
      qty: i.total_quantity,
      profit: i.total_profit,
      value: valueOf(i),
      pct: (valueOf(i) / base) * 100,
      color: idx < MIX_SLICES ? MIX_PALETTE[idx] : MIX_OTHER,
      rank: idx + 1,
      isOther: false,
    }))

  if (byProfit) {
    // Shop's share of extra services is pure profit (worker pay is already excluded by the API).
    const svc = num(serviceProfit.value)
    if (svc > 0.5) {
      rows.push({ key: '__services', name: 'Extra services', category: '', sales: svc, profit: svc, qty: null, value: svc, pct: (svc / base) * 100, color: '#8B5CF6', rank: null, isOther: true, isService: true })
    }
  } else if (!byQty) {
    // Shop's share of extra services (worker pay is already excluded by the API).
    const svc = num(serviceSales.value)
    if (svc > 0.5) {
      rows.push({ key: '__services', name: 'Extra services', category: '', sales: svc, profit: svc, qty: null, value: svc, pct: (svc / base) * 100, color: '#8B5CF6', rank: null, isOther: true, isService: true })
    }
    // Anything still unexplained (rounding, adjustments) stays visible instead of being hidden.
    const rest = base - rows.reduce((a, r) => a + r.value, 0)
    if (rest > 0.5) {
      // Older API without service_sales: the only non-product money in sales is the
      // owner's share of extra services, so the remainder is labelled as that.
      const legacy = serviceSales.value === null
      rows.push({
        key: legacy ? '__services' : '__other',
        name: legacy ? 'Extra services' : 'Other sales',
        category: '', sales: rest, profit: legacy ? rest : null, qty: null, value: rest, pct: (rest / base) * 100,
        color: legacy ? '#8B5CF6' : MIX_OTHER, rank: null, isOther: true, isService: legacy,
      })
    }
  }
  return rows
})

const hasMix = computed(() => mixList.value.some((r) => r.pct > 0))

const mixDonut = computed(() => {
  const list = mixList.value
  const rows = list.slice(0, MIX_SLICES).map((r) => ({ ...r }))
  const tail = list.slice(MIX_SLICES)
  if (tail.length) {
    const products = tail.filter((t) => !t.isOther).length
    rows.push({
      key: '__rest',
      name: products ? 'Other products' : tail.map((t) => t.name).join(' & '),
      category: '',
      sales: tail.reduce((a, r) => a + r.sales, 0),
      profit: tail.reduce((a, r) => a + num(r.profit), 0),
      qty: topMetric.value === 'qty' ? tail.reduce((a, r) => a + (r.qty || 0), 0) : null,
      value: tail.reduce((a, r) => a + r.value, 0),
      pct: tail.reduce((a, r) => a + r.pct, 0),
      color: MIX_OTHER,
      rank: null,
      isOther: true,
    })
  }
  return rows
})

const mixArcs = computed(() => {
  const C = 2 * Math.PI * 74
  const gap = mixDonut.value.length > 1 ? 3 : 0
  let acc = 0
  return mixDonut.value.map((r) => {
    const full = (r.pct / 100) * C
    const arc = { len: Math.max(full - gap, 0.5), offset: -acc, C }
    acc += full
    return arc
  })
})

// Which donut slice a list row belongs to (rows past the top slices share "Other").
function sliceOf(listIdx) {
  if (listIdx === null || listIdx === undefined) return null
  if (listIdx < MIX_SLICES) return listIdx
  return mixDonut.value.length > MIX_SLICES ? MIX_SLICES : null
}

const focusSlice = computed(() => {
  if (hoverSlice.value !== null) return hoverSlice.value
  if (hoverRow.value !== null) return sliceOf(hoverRow.value)
  return sliceOf(mixSel.value)
})
const centerRow = computed(() => {
  if (hoverSlice.value !== null) return mixDonut.value[hoverSlice.value] || null
  const li = hoverRow.value ?? mixSel.value
  return li === null || li === undefined ? null : mixList.value[li] || null
})

const visibleMix = computed(() => (showAllMix.value ? mixList.value : mixList.value.slice(0, MIX_PREVIEW)))

// r.value is the active metric (sales, profit or units), so this works for all three.
const mixValueText = (r) => (topMetric.value === 'qty' ? formatNumber(r.value) + ' units' : '₱' + price(r.value))

const mixInsight = computed(() => {
  const lead = mixList.value.find((r) => !r.isOther && r.rank === 1)
  if (!lead) return ''
  const p = periodLabel.value || 'this period'
  if (topMetric.value === 'qty') return `${lead.name} is ${lead.pct.toFixed(1)}% of the units sold in ${p}.`
  if (topMetric.value === 'profit') return `${lead.name} earns ${lead.pct.toFixed(1)}% of ${p} profit.`
  return `${lead.name} brings in ${lead.pct.toFixed(1)}% of ${p} sales.`
})
const mixConcentrated = computed(() => {
  const lead = mixList.value.find((r) => !r.isOther && r.rank === 1)
  return topMetric.value === 'sales' && !!lead && lead.pct >= 60
})

function pickMix(i) { mixSel.value = mixSel.value === i ? null : i }
function pickSlice(i) {
  // The grey "Other" slice opens the whole list instead of selecting one product.
  if (i >= MIX_SLICES) { showAllMix.value = true; return }
  pickMix(i)
}
function toggleShowAllMix() {
  showAllMix.value = !showAllMix.value
  if (!showAllMix.value && mixSel.value !== null && mixSel.value >= MIX_PREVIEW) mixSel.value = null
}
function setTopMetric(metric) {
  if (topMetric.value === metric) return
  topMetric.value = metric
  mixSel.value = null
  hoverSlice.value = null
  hoverRow.value = null
  tipClose()
  animateBarsIn()
}

/* ════════════════════════════════════════════════════════════
   HEATMAP: BUSIEST HOURS / DAYS / MONTHS
   (adapts to the period: Day → 24 hours, Week → 7-day strip, Month → calendar,
    Year → months, Range → strip for up to 10 days, otherwise a continuous calendar)
   Cells are shaded by Sales or by Transactions (calMetric). The side
   panel always keeps the profit / cost split and the sales + profit numbers.
════════════════════════════════════════════════════════════ */
const weekdays   = ['S', 'M', 'T', 'W', 'T', 'F', 'S']
const calMetric  = ref('total') // 'total' (sales) | 'tx' (transactions)
const heatSelKey = ref(null)

const RANGE_STRIP_MAX = 10   // ranges up to this many days use the big-card strip
const RANGE_DENSE_MIN = 100  // longer ranges use smaller calendar cells

// Day → 24 hourly cells, Week / short Range → day strip, Month / long Range → calendar, Year → 12 months.
const heatShape = computed(() => {
  if (mode.value === 'week') return 'day'
  if (mode.value === 'day') return 'hour'
  if (isYearRange.value) return 'year'
  if (mode.value === 'range') return rangeDays.value <= RANGE_STRIP_MAX ? 'day' : 'month'
  return mode.value
})
const heatDense = computed(() =>
  isYearRange.value ? rangeYearsCount.value > 1 : mode.value === 'range' && rangeDays.value > RANGE_DENSE_MIN
)

// Sunday-start week that contains the given YYYY-MM-DD.
function weekStartOf(dayStr) {
  const d = new Date(`${dayStr}T00:00:00`)
  d.setDate(d.getDate() - d.getDay())
  return d
}

// Hour / day / month buckets come straight from the main report.
const rowMap = computed(() => {
  const len = mode.value === 'year' ? 7 : mode.value === 'day' ? 5 : 10
  const m = {}
  chartRows.value.forEach((r) => { m[String(r.date).slice(0, len)] = r })
  return m
})

const heatCells = computed(() => {
  const out = []

  if (isYearRange.value) {
    // Range of years: one cell per month, with the year printed on each cell.
    const first = monthIdxOf(rangeStart.value.slice(0, 7))
    const last = monthIdxOf(rangeEnd.value.slice(0, 7))
    for (let i = first; i <= last; i++) {
      const y = Math.floor(i / 12)
      const mo = i % 12
      const key = `${y}-${pad(mo + 1)}`
      const d = new Date(y, mo, 1)
      const r = rowMap.value[key]
      out.push({
        key,
        label: d.toLocaleDateString('en-US', { month: 'short' }),
        mon: String(y),
        title: d.toLocaleDateString('en-US', { month: 'long', year: 'numeric' }),
        total: r ? r.total : 0,
        profit: r ? r.profit : 0,
        tx: r ? r.tx : 0,
        future: key > currentMonthValue,
        today: key === currentMonthValue,
      })
    }
  } else if (mode.value === 'year') {
    const y = selectedYear.value
    for (let mo = 1; mo <= 12; mo++) {
      const key = `${y}-${pad(mo)}`
      const d = new Date(y, mo - 1, 1)
      const r = rowMap.value[key]
      out.push({
        key,
        label: d.toLocaleDateString('en-US', { month: 'short' }),
        title: d.toLocaleDateString('en-US', { month: 'long', year: 'numeric' }),
        total: r ? r.total : 0,
        profit: r ? r.profit : 0,
        tx: r ? r.tx : 0,
        future: key > currentMonthValue,
        today: key === currentMonthValue,
      })
    }
  } else if (mode.value === 'month') {
    if (!selectedMonth.value) return []
    const [yy, mm] = selectedMonth.value.split('-').map(Number)
    const count = new Date(yy, mm, 0).getDate()
    const lead = new Date(yy, mm - 1, 1).getDay()
    for (let i = 0; i < lead; i++) out.push(null)
    for (let d = 1; d <= count; d++) {
      const key = `${yy}-${pad(mm)}-${pad(d)}`
      const dt = new Date(yy, mm - 1, d)
      const r = rowMap.value[key]
      out.push({
        key,
        label: String(d),
        title: dt.toLocaleDateString('en-US', { weekday: 'long', month: 'short', day: 'numeric' }),
        total: r ? r.total : 0,
        profit: r ? r.profit : 0,
        tx: r ? r.tx : 0,
        future: key > currentDayValue,
        today: key === currentDayValue,
      })
    }
  } else if (mode.value === 'day') {
    // Day mode: one cell per hour, using the same hourly buckets as the line graph.
    const isToday = selectedDay.value === currentDayValue
    const nowHour = new Date().getHours()
    const hourName = (h) => new Date(2000, 0, 1, h % 24).toLocaleTimeString('en-US', { hour: 'numeric' })
    for (let h = 0; h < 24; h++) {
      const key = `${pad(h)}:00`
      const r = rowMap.value[key]
      out.push({
        key,
        label: hourName(h),
        title: `${hourName(h)} – ${hourName(h + 1)}`,
        total: r ? r.total : 0,
        profit: r ? r.profit : 0,
        tx: r ? r.tx : 0,
        future: isToday && h > nowHour,
        today: isToday && h === nowHour,
      })
    }
  } else if (mode.value === 'range') {
    // Range mode: one cell per day from start to end.
    //   short range → big day cards (like Week)
    //   long range  → calendar grid aligned to Sunday, with the month name on each 1st
    const s = rangeStart.value
    const e = rangeEnd.value
    if (!s || !e) return []
    const len = dayDiff(s, e) + 1
    const strip = len <= RANGE_STRIP_MAX
    const start = new Date(`${s}T00:00:00`)
    if (!strip) for (let i = 0; i < start.getDay(); i++) out.push(null)
    for (let i = 0; i < len; i++) {
      const dt = new Date(start)
      dt.setDate(start.getDate() + i)
      const key = toDayStr(dt)
      const r = rowMap.value[key]
      out.push({
        key,
        label: strip ? dt.toLocaleDateString('en-US', { weekday: 'short' }) : String(dt.getDate()),
        num: String(dt.getDate()),
        mon: !strip && (i === 0 || dt.getDate() === 1) ? dt.toLocaleDateString('en-US', { month: 'short' }) : '',
        title: dt.toLocaleDateString('en-US', { weekday: 'long', month: 'short', day: 'numeric', year: 'numeric' }),
        total: r ? r.total : 0,
        profit: r ? r.profit : 0,
        tx: r ? r.tx : 0,
        future: key > currentDayValue,
        today: key === currentDayValue,
      })
    }
  } else {
    // Week mode: a Sun–Sat strip read from the main report.
    const anchor = selectedWeek.value
    if (!anchor) return []
    const start = new Date(`${anchor}T00:00:00`)
    const source = rowMap.value
    for (let i = 0; i < 7; i++) {
      const dt = new Date(start)
      dt.setDate(start.getDate() + i)
      const key = toDayStr(dt)
      const r = source[key]
      out.push({
        key,
        label: dt.toLocaleDateString('en-US', { weekday: 'short' }),
        num: String(dt.getDate()),
        title: dt.toLocaleDateString('en-US', { weekday: 'long', month: 'short', day: 'numeric' }),
        total: r ? r.total : 0,
        profit: r ? r.profit : 0,
        tx: r ? r.tx : 0,
        future: key > currentDayValue,
        today: key === currentDayValue,
      })
    }
  }

  const metric = calMetric.value
  const valueOf = (c) => (metric === 'tx' ? c.tx : c.total)
  const max = Math.max(0, ...out.filter(Boolean).map(valueOf))
  return out.map((c) => {
    if (!c) return null
    const v = valueOf(c)
    const ratio = max > 0 ? v / max : 0
    return { ...c, v, level: v <= 0 ? 0 : ratio > 0.75 ? 4 : ratio > 0.5 ? 3 : ratio > 0.25 ? 2 : 1 }
  })
})

const heatReal    = computed(() => heatCells.value.filter(Boolean))
const heatHasData = computed(() => heatReal.value.some((c) => c.total > 0 || c.profit > 0 || c.tx > 0))
// Total of the active metric across the visible cells (denominator for "share of week / month / year / range").
const heatSum     = computed(() => heatReal.value.reduce((a, c) => a + c.v, 0))

const heatMetricNoun = computed(() => (calMetric.value === 'tx' ? 'transactions' : 'sales'))
const heatShort      = (c) => (calMetric.value === 'tx' ? formatNumber(c.v) : '₱' + compact(c.v))
const heatValueText  = (c) => (calMetric.value === 'tx' ? `${formatNumber(c.v)} transactions` : '₱' + price(c.v))

// The busiest cell by the active metric (gets the ★ marker).
const heatPeakKey = computed(() => {
  let best = null
  for (const c of heatReal.value) {
    if (c.v > 0 && (!best || c.v > best.v)) best = c
  }
  return best ? best.key : null
})

const heatRangeWord = computed(() => ({ day: 'day', week: 'week', month: 'month', year: 'year', range: 'range' }[mode.value]))
const heatCellWord  = computed(() => (isYearRange.value ? 'month' : { day: 'hour', week: 'day', month: 'day', year: 'month', range: 'day' }[mode.value]))

const heatTitle = computed(() => {
  if (mode.value === 'day') return 'Busiest hours of the day'
  if (mode.value === 'week') return 'Busiest day of the week'
  if (isYearRange.value) return 'Busiest months in this range'
  if (mode.value === 'range') return 'Busiest days in this range'
  if (mode.value === 'year') return `Busiest months of ${periodLabel.value || 'the year'}`
  return `Busiest days in ${periodLabel.value || 'the month'}`
})
const heatSub = computed(() => {
  const what = isYearRange.value ? 'months' : { day: 'hours', week: 'days', month: 'days', year: 'months', range: 'days' }[mode.value]
  const by = calMetric.value === 'tx' ? 'more transactions' : 'higher sales'
  const art = mode.value === 'day' ? 'an' : 'a'
  const pick = `Hover or tap ${art} ${heatCellWord.value} for its numbers.`
  if (mode.value === 'week' && selectedWeek.value) {
    return `${formatWeekRange(selectedWeek.value)}. Darker ${what} had ${by}. ${pick}`
  }
  if (mode.value === 'range') {
    return `${formatRangeLabel(rangeStart.value, rangeEnd.value)}. Darker ${what} had ${by}. ${pick}`
  }
  return `Darker ${what} had ${by}. ${pick}`
})

const heatActive = computed(() => {
  const real = heatReal.value
  if (!real.length) return null
  const byKey = (k) => real.find((c) => c.key === k)
  let c = heatSelKey.value ? byKey(heatSelKey.value) : null
  if (!c) {
    // Otherwise open on the busiest cell so the panel is never empty.
    c = real.reduce((best, r) => (r.v > 0 && (!best || r.v > best.v) ? r : best), null)
  }
  return c || real[0]
})

const heatDetail = computed(() => {
  const c = heatActive.value
  if (!c) return null
  const active = heatReal.value.filter((r) => r.v > 0)
  const avg = active.length ? active.reduce((a, r) => a + r.v, 0) / active.length : 0
  return {
    cell: c,
    cost: Math.max(c.total - c.profit, 0),
    margin: c.total ? ((c.profit / c.total) * 100).toFixed(1) : '0.0',
    profitPct: c.total ? Math.min(100, Math.max(0, (c.profit / c.total) * 100)) : 0,
    share: heatSum.value ? ((c.v / heatSum.value) * 100).toFixed(1) : '0.0',
    vsAvg: avg ? ((c.v - avg) / avg) * 100 : 0,
    isBusiest: active.length > 1 && heatPeakKey.value === c.key,
  }
})

// Drill down: week / month / range → that day's report, year → that month's report.
const canOpenHeat = computed(() => {
  const c = heatActive.value
  if (!c || c.future) return false
  if (mode.value === 'day') return false // an hour has no report of its own
  return true
})
const openHeatLabel = computed(() => (heatShape.value === 'year' ? 'Open this month' : 'Open this day'))

function selectHeat(key) { heatSelKey.value = key }

async function openHeatCell() {
  const c = heatActive.value
  if (!c) return
  if (heatShape.value === 'year') {
    selectedMonth.value = c.key
    syncPickers('month')
    mode.value = 'month'
  } else {
    selectedDay.value = c.key
    syncPickers('day')
    mode.value = 'day'
  }
  await loadReports()
}

/* ════════════════════════════════════════════════════════════
   TOOLTIP ENGINE  (bars, heat cells, donut slices, stat cards)
   tipBind(getter) returns the event handlers to spread onto any element
   with v-bind. `getter` builds the tooltip content lazily, only when the
   tooltip is actually shown, so it always reflects the latest data.
     • mouse / pen : shows on hover, centered above the element
                     (flips below it when there is no room above)
     • touch       : shows on tap, hides after a few seconds or on the next tap elsewhere
     • keyboard    : shows on focus (only for keyboard focus)
   Options:
     { pointer: true } anchor to the cursor instead of the element
                       (used for donut slices, whose box is the whole ring)
     { tap: false }    skip the tap behaviour (when the element already
                       does something on tap, like opening a row)
   The attribute is named data-dash-tip on purpose: a plain `data-tip` is
   picked up by other tooltip scripts in the app and produced a duplicate popup.
   The trend line chart is NOT wired to this: it keeps its Chart.js tooltip.
════════════════════════════════════════════════════════════ */
const tip = reactive({
  show: false, x: 0, y: 0, below: false,
  content: { title: '', rows: [], note: '', color: '' },
})
let tipTimer = 0

function tipBind(getter, opts = {}) {
  const tap = opts.tap !== false
  const pointer = opts.pointer === true
  return {
    'data-dash-tip': '',
    onPointerenter: (e) => tipShow(e, getter, pointer),
    onPointermove: (e) => { if (pointer) tipMove(e) },
    onPointerleave: (e) => tipHide(e),
    onFocus: (e) => tipFocus(e, getter),
    onBlur: () => tipClose(),
    onClick: (e) => { if (tap) tipTap(e, getter, pointer) },
  }
}
function tipClampX(x) {
  const vw = window.innerWidth || 360
  const half = 128
  return Math.min(Math.max(x, half + 6), Math.max(vw - half - 6, half + 6))
}
// Centered above the element, or below it when it sits near the top.
function tipAnchor(el) {
  if (!el || !el.getBoundingClientRect) return
  const r = el.getBoundingClientRect()
  tip.below = r.top < 190
  tip.x = tipClampX(r.left + r.width / 2)
  tip.y = tip.below ? r.bottom + 10 : r.top - 10
}
// Follows the cursor (above it, or below when near the top).
function tipPointer(x, y) {
  tip.below = y < 170
  tip.x = tipClampX(x)
  tip.y = tip.below ? y + 20 : y - 14
}
function tipSet(getter) {
  const c = getter() || {}
  tip.content = { title: c.title || '', rows: c.rows || [], note: c.note || '', color: c.color || '' }
  tip.show = true
}
function tipShow(e, getter, pointer) {
  if (e.pointerType === 'touch') return
  clearTimeout(tipTimer)
  tipSet(getter)
  if (pointer) tipPointer(e.clientX, e.clientY)
  else tipAnchor(e.currentTarget)
}
function tipMove(e) {
  if (e.pointerType === 'touch' || !tip.show) return
  tipPointer(e.clientX, e.clientY)
}
function tipHide(e) {
  if (e && e.pointerType === 'touch') return
  tipClose()
}
function tipClose() {
  clearTimeout(tipTimer)
  tip.show = false
}
function tipFocus(e, getter) {
  const el = e.currentTarget
  if (!el || !el.matches || !el.matches(':focus-visible')) return
  tipSet(getter)
  tipAnchor(el)
}
function tipTap(e, getter, pointer) {
  if (e.pointerType !== 'touch' && e.pointerType !== 'pen') return
  clearTimeout(tipTimer)
  tipSet(getter)
  if (pointer) tipPointer(e.clientX, e.clientY)
  else tipAnchor(e.currentTarget)
  tipTimer = setTimeout(tipClose, 3200)
}

/* ── Tooltip content ── */
function heroTip(kind) {
  if (kind === 'sales') {
    return {
      title: 'Total sales',
      rows: [
        { k: 'Sales', v: peso(salesTotal.value) },
        { k: 'Transactions', v: formatNumber(txCount.value) },
        { k: 'Average sale', v: peso(avgTransaction.value) },
        { k: 'Items sold', v: formatNumber(itemsSold.value) },
      ],
    }
  }
  const cost = Math.max(num(salesTotal.value) - num(profitTotal.value), 0)
  return {
    title: 'Profit',
    rows: [
      { k: 'Profit', v: peso(profitTotal.value), tone: 'good' },
      { k: 'Cost of goods', v: peso(cost) },
      { k: 'Sales', v: peso(salesTotal.value) },
      { k: 'Margin', v: profitMarginPct.value + '%' },
    ],
  }
}
function marginTip() {
  return {
    title: 'Profit margin',
    note: 'Profit divided by total sales for this period.',
    rows: [
      { k: 'Margin', v: profitMarginPct.value + '%' },
      { k: 'Profit', v: peso(profitTotal.value), tone: 'good' },
      { k: 'Sales', v: peso(salesTotal.value) },
    ],
  }
}
function trendTip() {
  const t = salesTrend.value
  if (!t.available) return { title: 'No earlier period to compare.' }
  const cur = num(salesTotal.value)
  const prev = num(previousTotal.value)
  const diff = cur - prev
  const rows = [
    { k: 'This period', v: peso(cur) },
    { k: comparisonLabel.value || 'Previous', v: peso(prev) },
  ]
  if (!t.isNew) rows.push({ k: diff >= 0 ? 'Ahead by' : 'Behind by', v: peso(Math.abs(diff)), tone: diff >= 0 ? 'good' : 'bad' })
  return {
    title: `vs ${comparisonLabel.value || 'previous period'}`,
    rows,
    note: t.isNew ? 'There were no sales in the earlier period.' : '',
  }
}
function statTip(key) {
  const p = peak.value
  const b = bestSeller.value
  switch (key) {
    case 'items':
      return { title: 'Items sold', rows: [
        { k: 'Units sold', v: formatNumber(itemsSold.value) },
        { k: 'Transactions', v: formatNumber(txCount.value) },
        { k: 'Items per sale', v: basketSize.value },
      ] }
    case 'tx':
      return { title: 'Transactions', note: 'Total sales divided by transactions gives the average sale.', rows: [
        { k: 'Completed sales', v: formatNumber(txCount.value) },
        { k: 'Average sale', v: peso(avgTransaction.value) },
        { k: 'Total sales', v: peso(salesTotal.value) },
      ] }
    case 'peak': {
      if (!p) return { title: peakWord.value, note: 'No sales recorded yet.' }
      const share = num(salesTotal.value) ? ((p.total / num(salesTotal.value)) * 100).toFixed(1) : '0.0'
      return { title: peakWord.value, rows: [
        { k: bucketWord.value, v: p.title },
        { k: 'Sales', v: peso(p.total) },
        { k: 'Profit', v: peso(p.profit), tone: 'good' },
        { k: 'Share of period', v: share + '%' },
      ] }
    }
    case 'best': {
      if (!b) return { title: 'Best seller', note: 'No sales recorded yet.' }
      return { title: b.ProductName, rows: [
        { k: 'Units sold', v: formatNumber(b.total_quantity) },
        { k: 'Sales', v: peso(b.total_sales) },
        { k: 'Average price', v: peso(avgPrice(b)) },
        { k: 'Share of sales', v: b.sharePct + '%' },
        ...(b.CategoryName ? [{ k: 'Category', v: b.CategoryName }] : []),
      ] }
    }
    default:
      return { title: '' }
  }
}
function heatTip(c) {
  if (!c) return { title: '' }
  const title = c.title
  if (!(c.total > 0 || c.tx > 0)) return { title, note: `No sales in this ${heatCellWord.value}.` }
  const active = heatReal.value.filter((r) => r.v > 0)
  const avg = active.length ? active.reduce((a, r) => a + r.v, 0) / active.length : 0
  const vs = avg ? ((c.v - avg) / avg) * 100 : 0
  const share = heatSum.value ? ((c.v / heatSum.value) * 100).toFixed(1) : '0.0'
  const margin = c.total ? ((c.profit / c.total) * 100).toFixed(1) : '0.0'
  return { title, rows: [
    { k: 'Transactions', v: formatNumber(c.tx) },
    { k: 'Sales', v: peso(c.total) },
    { k: 'Profit', v: peso(c.profit), tone: 'good' },
    { k: 'Margin', v: margin + '%' },
    { k: `Share of ${heatRangeWord.value} ${heatMetricNoun.value}`, v: share + '%' },
    { k: `Vs ${seriesWord.value.toLowerCase()} average`, v: `${vs >= 0 ? '+' : ''}${vs.toFixed(1)}%`, tone: vs >= 0 ? 'good' : 'bad' },
  ] }
}
function splitTip(kind) {
  const d = heatDetail.value
  if (!d) return { title: '' }
  const isProfit = kind === 'profit'
  const value = isProfit ? d.cell.profit : d.cost
  const pct = d.cell.total ? (value / d.cell.total) * 100 : 0
  return {
    title: isProfit ? 'Profit' : 'Cost of goods',
    color: isProfit ? '#10b981' : '#EA580C',
    rows: [
      { k: 'Amount', v: peso(value) },
      { k: 'Share of sales', v: pct.toFixed(1) + '%' },
      { k: 'Total sales', v: peso(d.cell.total) },
    ],
  }
}
function mixTip(r) {
  if (!r) return { title: '' }
  const shareLabel = { sales: 'Share of sales', qty: 'Share of units', profit: 'Share of profit' }[topMetric.value]
  const rows = [
    { k: shareLabel, v: r.pct.toFixed(1) + '%' },
    { k: 'Sales', v: peso(r.sales) },
  ]
  if (r.profit !== null && r.profit !== undefined) {
    rows.push({ k: 'Profit', v: peso(r.profit), tone: r.profit >= 0 ? 'good' : 'bad' })
  }
  let note = ''
  if (!r.isOther) {
    if (r.sales) rows.push({ k: 'Margin', v: ((r.profit / r.sales) * 100).toFixed(1) + '%' })
    rows.push({ k: 'Units sold', v: formatNumber(r.qty) })
    rows.push({ k: 'Average price', v: peso(r.qty ? r.sales / r.qty : 0) })
    if (r.category) rows.push({ k: 'Category', v: r.category })
  } else {
    if (r.qty !== null && r.qty !== undefined && r.qty > 0) rows.push({ k: 'Units sold', v: formatNumber(r.qty) })
    if (r.isService) note = 'Your share of extra services (worker pay excluded).'
  }
  if (r.rank) rows.unshift({ k: 'Rank', v: '#' + r.rank })
  return { title: r.name, color: r.color, rows, note }
}
function coverageTip() {
  const c = stockCoverage.value
  if (!c) return { title: '' }
  return {
    title: 'Item coverage',
    note: 'Well stocked items are available to sell and not running low.',
    rows: [
      { k: 'Well stocked', v: formatNumber(c.active), tone: 'good' },
      { k: 'Other items', v: formatNumber(Math.max(c.total - c.active, 0)) },
      { k: 'Total items', v: formatNumber(c.total) },
      { k: 'Coverage', v: c.pct + '%' },
    ],
  }
}
function invTip(box) {
  const link = invLink(box)
  const hint = invHint(box)
  const note = [hint, link ? 'Select to open the product list.' : ''].filter(Boolean).join(' ')
  const tone = invTone(box)
  return {
    title: box.label,
    note,
    rows: [{ k: 'Count', v: formatNumber(box.value), tone: tone === 'alert' ? 'bad' : tone === 'warn' ? 'warn' : '' }],
  }
}

/* ════════════════════════════════════════════════════════════
   API
   Week mode calls GET /api/reports with
     { mode: 'week', start: 'YYYY-MM-DD', end: 'YYYY-MM-DD' }
   (start = Sunday, end = Saturday) and expects the same response shape
   as month mode, with monthly_sales / monthly_profit dated per day.

   Range mode calls GET /api/reports with
     { mode: 'range', start: 'YYYY-MM-DD', end: 'YYYY-MM-DD' }
   (both inclusive, up to 366 days) and expects EXACTLY the same response
   as week mode: monthly_sales / monthly_profit with one row per day
   ('YYYY-MM-DD').

   A "range of days / weeks / months" in the UI is still just this one
   'range' request: weeks start on a Sunday and end on a Saturday, months start
   on the 1st and end on the last day, and the end never goes past today.

   monthly_sales rows also carry `transactions`; top_selling rows carry
   `total_profit`; the payload carries `service_profit`, and the people
   lists: top_customers, walk_in, top_services, top_workers.
════════════════════════════════════════════════════════════ */
// Guards against out-of-order responses when the person clicks quickly.
let requestSeq = 0

// A range of years needs no backend change: each year is loaded with the normal
// 'year' report (monthly buckets) and the results are merged here.
function yearsOf(start, end) {
  const a = Number(start.slice(0, 4))
  const b = Number(end.slice(0, 4))
  return Array.from({ length: Math.max(b - a + 1, 1) }, (_, i) => a + i)
}

// Merges per-year lists into one: rows with the same key are added together.
function mergeRows(lists, keyOf, sumFields) {
  const map = new Map()
  lists.forEach((list) => (list ?? []).forEach((r) => {
    const k = keyOf(r)
    const cur = map.get(k)
    if (!cur) { map.set(k, { ...r }); return }
    sumFields.forEach((f) => { cur[f] = round2(num(cur[f]) + num(r[f])) })
    if (r.last_visit) cur.last_visit = r.last_visit // years run oldest → newest
  }))
  return [...map.values()]
}

function mergeYearReports(list) {
  const sum = (idx) => list.reduce((a, d) => a + parseDisplayNumber(d?.sales_activity?.[idx]?.value), 0)
  const hasService = list.some((d) => d?.service_sales !== undefined && d?.service_sales !== null)

  const byProduct = new Map()
  list.forEach((d) => {
    ;(d?.top_selling ?? []).forEach((i) => {
      const k = String(i.ProductID ?? i.ProductName)
      const cur = byProduct.get(k)
      if (!cur) {
        byProduct.set(k, { ...i, total_sales: num(i.total_sales), total_quantity: num(i.total_quantity), total_profit: num(i.total_profit) })
      } else {
        cur.total_sales += num(i.total_sales)
        cur.total_quantity += num(i.total_quantity)
        cur.total_profit += num(i.total_profit)
      }
    })
  })

  const serviceFields = ['jobs', 'charged', 'shop_share', 'worker_pay']
  const latest = list[list.length - 1] ?? {}
  return {
    sales_activity: [
      { label: 'Sales',        value: peso(sum(0)) },
      { label: 'Items sold',   value: Math.round(sum(1)) },
      { label: 'Transactions', value: Math.round(sum(2)) },
      { label: 'Profit',       value: peso(sum(3)) },
    ],
    inventory_summary: latest.inventory_summary, // current stock, same in every response
    top_selling: [...byProduct.values()],
    monthly_sales: list.flatMap((d) => d?.monthly_sales ?? []),
    monthly_profit: list.flatMap((d) => d?.monthly_profit ?? d?.daily_profit ?? []),
    monthly_total: list.reduce((a, d) => a + num(d?.monthly_total), 0),
    service_sales: hasService ? list.reduce((a, d) => a + num(d?.service_sales), 0) : null,
    service_profit: list.reduce((a, d) => a + num(d?.service_profit), 0),

    // People and services
    top_customers: mergeRows(list.map((d) => d?.top_customers), (r) => r.id, ['total_spent', 'visits'])
      .sort((a, b) => b.total_spent - a.total_spent),
    walk_in: {
      visits: list.reduce((a, d) => a + num(d?.walk_in?.visits), 0),
      total:  list.reduce((a, d) => a + num(d?.walk_in?.total), 0),
    },
    top_services: mergeRows(list.map((d) => d?.top_services), (r) => String(r.name).toLowerCase(), serviceFields)
      .sort((a, b) => b.charged - a.charged),
    top_workers: mergeRows(list.map((d) => d?.top_workers), (r) => String(r.name).toLowerCase(), serviceFields)
      .sort((a, b) => b.jobs - a.jobs),
  }
}

async function fetchYearRange() {
  const years = yearsOf(rangeStart.value, rangeEnd.value)
  const res = await Promise.all(
    years.map((y) => api.get('/api/reports', { params: { mode: 'year', year: y, include_sales: 0 } }))
  )
  return mergeYearReports(res.map((r) => r.data))
}

// Lightweight call: only the previous period's total, for the trend badge.
async function fetchPrevious() {
  try {
    if (isYearRange.value) {
      // The same number of years right before the selected ones.
      const { start, end } = rangeShifted(-1, false)
      const res = await Promise.all(
        yearsOf(start, end).map((y) => api.get('/api/reports', { params: { mode: 'year', year: y, totals_only: 1 } }))
      )
      return { total: res.reduce((a, r) => a + num(r.data?.monthly_total), 0), label: formatRangeLabel(start, end) }
    }
    const { params, label } = periodParams(-1)
    const res = await api.get('/api/reports', { params: { ...params, totals_only: 1 } })
    return { total: num(res.data?.monthly_total), label }
  } catch (err) {
    console.error('Previous period fetch error:', err)
    return null
  }
}

async function loadReports() {
  const seq = ++requestSeq
  loading.value = true
  loadError.value = ''
  tipClose()

  try {
    const { params, label } = periodParams(0)

    const [d, prev] = await Promise.all([
      isYearRange.value
        ? fetchYearRange()
        : api.get('/api/reports', { params: { ...params, include_sales: 0 } }).then((r) => r.data),
      fetchPrevious(),
    ])
    if (seq !== requestSeq) return

    salesActivityRaw.value     = d.sales_activity    ?? salesActivityRaw.value
    inventorySummary.value     = d.inventory_summary ?? inventorySummary.value
    topSellingItems.value      = d.top_selling       ?? []
    monthlySales.value         = d.monthly_sales     ?? []
    monthlyProfitSeries.value  = d.monthly_profit    ?? d.daily_profit ?? []
    salesTotal.value           = num(d.monthly_total)
    serviceSales.value         = d.service_sales === undefined || d.service_sales === null ? null : num(d.service_sales)
    serviceProfit.value        = num(d.service_profit)
    periodLabel.value          = d.selected_period?.label ?? label

    // People and services
    topCustomers.value = d.top_customers ?? []
    walkIn.value       = d.walk_in ?? { visits: 0, total: 0 }
    topServices.value  = d.top_services ?? []
    topWorkers.value   = d.top_workers ?? []
    showAllPeople.value = false

    previousTotal.value   = prev ? prev.total : null
    comparisonLabel.value = prev ? prev.label : ''

    // Summary cards are index-based because the API labels change per mode.
    const act = salesActivityRaw.value
    itemsSold.value   = parseDisplayNumber(act[1]?.value)
    txCount.value     = parseDisplayNumber(act[2]?.value)
    profitTotal.value = parseDisplayNumber(act[3]?.value)

    animateTo({
      sales: salesTotal.value,
      profit: profitTotal.value,
      items: itemsSold.value,
      tx: txCount.value,
    })

    lastUpdated.value = new Date().toLocaleTimeString('en-PH', { hour: 'numeric', minute: '2-digit' })
    mixSel.value = null
    hoverSlice.value = null
    hoverRow.value = null
    heatSelKey.value = null
    buildChart()
    await nextTick()
    animateBarsIn()
  } catch (err) {
    if (seq !== requestSeq) return
    console.error('Reports API error:', err)
    loadError.value = err?.response?.data?.message || 'Could not load this report. Check your connection and try again.'
  } finally {
    if (seq === requestSeq) loading.value = false
  }
}

/* ════════════════════════════════════════════════════════════
   COPY  (organised plain-text report)
════════════════════════════════════════════════════════════ */
const LINE_W = 64
const heavyRule = () => '═'.repeat(LINE_W)
const lightRule = () => '─'.repeat(LINE_W)
const kv = (label, value, w = 26) => `  ${String(label).padEnd(w, ' ')}${value}`
const section = (title) => ['', title.toUpperCase(), lightRule()]
const clip = (s, n) => (String(s).length > n ? String(s).slice(0, n - 1) + '…' : String(s))

function buildReportText() {
  const L = []
  const generated = formatStamp()
  const status = isCurrentPeriod.value ? ' (in progress)' : ''

  /* Header */
  L.push(heavyRule())
  L.push(`${BUSINESS_NAME.toUpperCase()} — ${BUSINESS_TAGLINE}`)
  L.push(reportTypeLabel.value.toUpperCase())
  L.push(heavyRule())
  L.push(kv('Period', `${periodLabel.value || ''}${status}`, 12))
  L.push(kv('Generated', generated, 12))
  L.push(kv('Currency', 'Philippine Peso (₱)', 12))

  /* Executive summary */
  L.push(...section('Executive summary'))
  L.push(kv('Total sales', peso(salesTotal.value)))
  L.push(kv('Profit', `${peso(profitTotal.value)}  (${profitMarginPct.value}% margin)`))
  if (trendPlain.value) L.push(kv('Sales trend', trendPlain.value))
  L.push(kv('Items sold', formatNumber(itemsSold.value)))
  L.push(kv('Transactions', formatNumber(txCount.value)))
  L.push(kv('Avg. per transaction', peso(avgTransaction.value)))
  L.push(kv('Items per transaction', basketSize.value))
  if (peak.value) L.push(kv(peakWord.value, `${peak.value.title}  (${peso(peak.value.total)})`))
  if (bestSeller.value) L.push(kv('Best seller', `${bestSeller.value.ProductName}  (${bestSeller.value.sharePct}% of sales)`))

  /* Top sellers */
  L.push(...section(`Top selling items — by ${rankedByText.value}`))
  if (rankedTopItems.value.length) {
    const items = rankedTopItems.value
    const nameW = Math.min(30, Math.max(7, ...items.map((i) => String(i.ProductName).length)))
    const qtyW  = Math.max(3, ...items.map((i) => formatNumber(i.total_quantity).length))
    const salW  = Math.max(5, ...items.map((i) => peso(i.total_sales).length))
    const proW  = Math.max(6, ...items.map((i) => peso(i.total_profit).length))
    L.push(`  ${'#'.padStart(3)}  ${'Product'.padEnd(nameW)}  ${'Qty'.padStart(qtyW)}  ${'Sales'.padStart(salW)}  ${'Profit'.padStart(proW)}  Share`)
    items.forEach((i) => {
      L.push(
        `  ${String(i.rank).padStart(3)}  ${clip(i.ProductName, nameW).padEnd(nameW)}  ${formatNumber(i.total_quantity).padStart(qtyW)}  ${peso(i.total_sales).padStart(salW)}  ${peso(i.total_profit).padStart(proW)}  ${i.sharePct}%`
      )
    })
    L.push(`  ${' '.repeat(3)}  ${'TOTAL'.padEnd(nameW)}  ${formatNumber(topTotals.value.qty).padStart(qtyW)}  ${peso(topTotals.value.sales).padStart(salW)}  ${peso(topTotals.value.profit).padStart(proW)}`)
  } else {
    L.push('  No sales recorded for this period.')
  }

  /* Breakdown */
  L.push(...section(`${seriesWord.value} breakdown`))
  if (breakdownRows.value.length) {
    const rows  = breakdownRows.value
    const perW  = Math.max(bucketWord.value.length, ...rows.map((r) => formatPointTitle(r.date).length))
    const salW  = Math.max(5, ...rows.map((r) => peso(r.total).length), peso(salesTotal.value).length)
    const proW  = Math.max(6, ...rows.map((r) => peso(r.profit).length), peso(profitTotal.value).length)
    L.push(`  ${bucketWord.value.padEnd(perW)}  ${'Sales'.padStart(salW)}  ${'Profit'.padStart(proW)}  Margin`)
    rows.forEach((r) => {
      L.push(`  ${formatPointTitle(r.date).padEnd(perW)}  ${peso(r.total).padStart(salW)}  ${peso(r.profit).padStart(proW)}  ${rowMargin(r)}%`)
    })
    L.push(`  ${'TOTAL'.padEnd(perW)}  ${peso(salesTotal.value).padStart(salW)}  ${peso(profitTotal.value).padStart(proW)}  ${profitMarginPct.value}%`)
  } else {
    L.push('  No sales recorded for this period.')
  }

  /* Customers */
  L.push(...section('Customers (top 10)'))
  if (topCustomers.value.length) {
    topCustomers.value.slice(0, 10).forEach((c, i) =>
      L.push(`  ${String(i + 1).padStart(3)}  ${clip(c.name, 28).padEnd(28)}  ${peso(c.total_spent).padStart(14)}  ${c.visits} ${c.visits === 1 ? 'visit' : 'visits'}`))
  } else {
    L.push('  No customers recorded for this period.')
  }
  if (walkIn.value.visits) {
    L.push(`       Walk-in sales: ${walkIn.value.visits} ${walkIn.value.visits === 1 ? 'sale' : 'sales'}, ${peso(walkIn.value.total)}`)
  }

  /* Services and workers */
  for (const [title, list] of [['Services', topServices.value], ['Workers', topWorkers.value]]) {
    L.push(...section(`${title} (top 10)`))
    if (!list.length) { L.push('  Nothing recorded for this period.'); continue }
    list.slice(0, 10).forEach((s, i) =>
      L.push(`  ${String(i + 1).padStart(3)}  ${clip(s.name, 24).padEnd(24)}  ${String(s.jobs).padStart(3)} ${s.jobs === 1 ? 'job ' : 'jobs'}  charged ${peso(s.charged)}  shop ${peso(s.shop_share)}  worker ${peso(s.worker_pay)}`))
  }

  /* Inventory */
  L.push(...section('Inventory snapshot (current stock)'))
  inventorySummary.value.forEach((item) => {
    const tone = invTone(item)
    const flag = tone === 'alert' ? '   ⚠ restock now' : tone === 'warn' ? '   ⚠ reorder soon' : ''
    L.push(kv(item.label, `${formatNumber(item.value)}${flag}`))
  })
  if (stockCoverage.value) {
    L.push(kv('Well stocked', `${stockCoverage.value.active} of ${stockCoverage.value.total} items (${stockCoverage.value.pct}%)`))
  }

  L.push('')
  L.push(heavyRule())
  L.push(`End of report · ${BUSINESS_NAME} · ${generated}`)

  return L.join('\n')
}

/* ════════════════════════════════════════════════════════════
   CSV  (sectioned, spreadsheet-friendly)
════════════════════════════════════════════════════════════ */
// Quotes when needed, and neutralises spreadsheet-formula injection
// (a product named "=HYPERLINK(...)" would otherwise execute in Excel).
function csvEscape(value) {
  let s = value === null || value === undefined ? '' : String(value)
  if (typeof value === 'string' && /^[=+\-@\t\r]/.test(s)) s = "'" + s
  return /[",\r\n]/.test(s) ? `"${s.replace(/"/g, '""')}"` : s
}

function buildReportCSV() {
  const rows = []
  const blank = () => rows.push([])
  const head  = (title) => { blank(); rows.push([title.toUpperCase()]) }

  /* Report information */
  rows.push([`${BUSINESS_NAME} — ${reportTypeLabel.value}`])
  rows.push(['Report information'])
  rows.push(['Business', BUSINESS_NAME])
  rows.push(['Report type', reportTypeLabel.value])
  rows.push(['Period', periodLabel.value || ''])
  if (mode.value === 'range') {
    rows.push(['Range of', `${rangeUnit.value}s`])
    rows.push(['Range start', rangeStart.value])
    rows.push(['Range end', rangeEnd.value])
    rows.push(['Days in range', rangeDays.value])
  }
  rows.push(['Status', isCurrentPeriod.value ? 'In progress' : 'Closed'])
  rows.push(['Grouped by', bucketWord.value])
  rows.push(['Generated', formatStamp()])
  rows.push(['Currency', 'PHP (Philippine Peso)'])

  /* Summary */
  head('Summary')
  rows.push(['Metric', 'Value', 'Notes'])
  rows.push(['Total sales (PHP)', round2(salesTotal.value), trendPlain.value])
  rows.push(['Profit (PHP)', round2(profitTotal.value), ''])
  rows.push(['Profit margin (%)', Number(profitMarginPct.value), 'Profit ÷ total sales'])
  rows.push(['Items sold', Math.round(itemsSold.value), ''])
  rows.push(['Transactions', Math.round(txCount.value), ''])
  rows.push(['Avg. per transaction (PHP)', round2(avgTransaction.value), ''])
  rows.push(['Items per transaction', Number(basketSize.value), ''])
  rows.push([peakWord.value, peak.value ? peak.value.title : '', peak.value ? `PHP ${price(peak.value.total)} in sales` : ''])
  rows.push(['Best seller', bestSeller.value ? bestSeller.value.ProductName : '', bestSeller.value ? `${bestSeller.value.sharePct}% of sales` : ''])

  /* Top sellers */
  head(`Top selling items (ranked by ${rankedByText.value})`)
  rows.push(['Rank', 'Product', 'Category', 'Quantity sold', 'Avg. price (PHP)', 'Total sales (PHP)', 'Profit (PHP)', 'Share (%)'])
  rankedTopItems.value.forEach((i) => {
    rows.push([i.rank, i.ProductName, i.CategoryName || '', i.total_quantity, round2(avgPrice(i)), round2(i.total_sales), round2(i.total_profit), Number(i.sharePct)])
  })
  if (rankedTopItems.value.length) {
    rows.push(['', 'TOTAL', '', topTotals.value.qty, '', round2(topTotals.value.sales), round2(topTotals.value.profit), ''])
  }

  /* Breakdown */
  head(`${seriesWord.value} breakdown`)
  rows.push([bucketWord.value, 'Sales (PHP)', 'Profit (PHP)', 'Transactions', 'Margin (%)', 'Share of period sales (%)'])
  chartRows.value.forEach((r) => {
    rows.push([formatPointTitle(r.date), round2(r.total), round2(r.profit), Math.round(r.tx), Number(rowMargin(r)), Number(rowShare(r))])
  })
  if (chartRows.value.length) {
    rows.push(['TOTAL', round2(salesTotal.value), round2(profitTotal.value), Math.round(txCount.value), Number(profitMarginPct.value), 100])
  }

  /* Customers, services, workers (all rows the page received) */
  head('Customers')
  rows.push(['Customer', 'Visits', 'Shop sales (PHP)', 'Last visit'])
  topCustomers.value.forEach((c) => rows.push([c.name, c.visits, round2(c.total_spent), c.last_visit]))
  rows.push(['Walk-in (no name)', walkIn.value.visits, round2(walkIn.value.total), ''])

  head('Services')
  rows.push(['Service', 'Jobs', 'Charged (PHP)', 'Shop share (PHP)', 'Worker pay (PHP)'])
  topServices.value.forEach((s) => rows.push([s.name, s.jobs, round2(s.charged), round2(s.shop_share), round2(s.worker_pay)]))

  head('Workers')
  rows.push(['Worker', 'Jobs', 'Charged (PHP)', 'Shop share (PHP)', 'Worker pay (PHP)'])
  topWorkers.value.forEach((w) => rows.push([w.name, w.jobs, round2(w.charged), round2(w.shop_share), round2(w.worker_pay)]))

  /* Inventory */
  head('Inventory snapshot (current stock)')
  rows.push(['Metric', 'Value'])
  inventorySummary.value.forEach((item) => rows.push([item.label, item.value]))
  if (stockCoverage.value) rows.push(['Well stocked (%)', stockCoverage.value.pct])

  blank()
  rows.push(['End of report'])

  return rows.map((r) => r.map(csvEscape).join(',')).join('\r\n')
}

function reportFileSlug() {
  const fallback =
    mode.value === 'year' ? selectedYear.value
    : mode.value === 'month' ? selectedMonth.value
    : mode.value === 'week' ? selectedWeek.value
    : mode.value === 'range' ? `${rangeStart.value}_to_${rangeEnd.value}`
    : selectedDay.value
  const base = periodLabel.value || fallback
  const biz = BUSINESS_NAME.replace(/[^a-z0-9]+/gi, '-').toLowerCase()
  return `${biz}-sales-report-${String(base).replace(/[^a-z0-9]+/gi, '-').toLowerCase()}`
}

const copyState = ref('idle') // 'idle' | 'copying' | 'copied' | 'error'
const csvState  = ref('idle') // 'idle' | 'done'

async function copyReport() {
  if (copyState.value === 'copying') return
  copyState.value = 'copying'
  try {
    const text = buildReportText()
    if (navigator.clipboard && navigator.clipboard.writeText) {
      await navigator.clipboard.writeText(text)
    } else {
      const textarea = document.createElement('textarea')
      textarea.value = text
      textarea.style.position = 'fixed'
      textarea.style.opacity = '0'
      document.body.appendChild(textarea)
      textarea.select()
      document.execCommand('copy')
      document.body.removeChild(textarea)
    }
    copyState.value = 'copied'
  } catch (err) {
    console.error('Copy report failed:', err)
    copyState.value = 'error'
  } finally {
    setTimeout(() => { copyState.value = 'idle' }, 1800)
  }
}

function exportCSV() {
  try {
    // BOM so Excel reads ₱ / — / ▲ correctly as UTF-8.
    const blob = new Blob(['\uFEFF' + buildReportCSV()], { type: 'text/csv;charset=utf-8;' })
    const url = URL.createObjectURL(blob)
    const a = document.createElement('a')
    a.href = url
    a.download = `${reportFileSlug()}.csv`
    document.body.appendChild(a)
    a.click()
    document.body.removeChild(a)
    URL.revokeObjectURL(url)
    csvState.value = 'done'
    setTimeout(() => { csvState.value = 'idle' }, 1800)
  } catch (err) {
    console.error('CSV export failed:', err)
  }
}

/* ════════════════════════════════════════════════════════════
   CHART
════════════════════════════════════════════════════════════ */
let chartInstance = null
let themeObserver = null
let chartWasNarrow = false
let resizeTimer = 0
const legendState = ref({})

const isDark = () => document.documentElement.getAttribute('data-theme') === 'dark'
function chartColors(forceLight = false) {
  const dark = !forceLight && isDark()
  return {
    grid:     dark ? 'rgba(255,255,255,0.05)' : forceLight ? '#E2E8F0' : 'rgba(168,162,158,0.12)',
    tick:     dark ? '#8B90A8'                : forceLight ? '#475569' : '#78716C',
    // Tooltip: white card in light mode, dark card in dark mode
    ttBg:     dark ? '#1E2130'                : '#FFFFFF',
    ttTitle:  dark ? '#8B90A8'                : '#64748B',
    ttBody:   dark ? '#E8EAF0'                : '#0F172A',
    ttBorder: dark ? 'rgba(255,255,255,0.08)' : '#CBD5E1',
  }
}

// Bucket keys arrive as "HH:00" (day), "YYYY-MM-DD" (week / month / range) or "YYYY-MM" (year).
function parseBucket(raw) {
  const s = String(raw ?? '')
  let m = s.match(/^(\d{1,2}):\d{2}$/)
  if (m) return { kind: 'hour', date: new Date(2000, 0, 1, Number(m[1])) }
  m = s.match(/^(\d{4})-(\d{2})-(\d{2})/)
  if (m) return { kind: 'day', date: new Date(Number(m[1]), Number(m[2]) - 1, Number(m[3])) }
  m = s.match(/^(\d{4})-(\d{2})$/)
  if (m) return { kind: 'month', date: new Date(Number(m[1]), Number(m[2]) - 1, 1) }
  return null
}

function formatPointLabel(raw) {
  const b = parseBucket(raw)
  if (!b) return String(raw ?? '')
  if (b.kind === 'hour')  return b.date.toLocaleTimeString('en-US', { hour: 'numeric' })
  if (b.kind === 'month') {
    const mon = b.date.toLocaleDateString('en-US', { month: 'short' })
    // Across several years "Jan" alone is ambiguous, so add the year.
    return isYearRange.value ? `${mon} ’${String(b.date.getFullYear()).slice(-2)}` : mon
  }
  return b.date.toLocaleDateString('en-US', { month: 'short', day: 'numeric' })
}
function formatPointTitle(raw) {
  const b = parseBucket(raw)
  if (!b) return String(raw ?? '')
  if (b.kind === 'hour')  return b.date.toLocaleTimeString('en-US', { hour: 'numeric', minute: '2-digit' })
  if (b.kind === 'month') return b.date.toLocaleDateString('en-US', { month: 'long', year: 'numeric' })
  return b.date.toLocaleDateString('en-US', { weekday: 'short', month: 'short', day: 'numeric' })
}

function hoverCursor(evt, elements) {
  try {
    if (evt?.native?.target) evt.native.target.style.cursor = elements.length ? 'pointer' : 'default'
  } catch (e) { /* no-op */ }
}

function toggleDataset(datasetIndex) {
  if (!chartInstance) return
  const meta = chartInstance.getDatasetMeta(datasetIndex)
  meta.hidden = meta.hidden === null ? !chartInstance.isDatasetVisible(datasetIndex) : !meta.hidden
  chartInstance.update()
  legendState.value = { ...legendState.value, [datasetIndex]: meta.hidden }
}

// One config for both the live chart and the print snapshot.
//   print: static, no tooltip, light palette, fixed size (rendered off-screen)
function makeChartConfig(ctx, { print = false } = {}) {
  const c = chartColors(print)
  const narrow = !print && isNarrowViewport()
  const gh = print ? 300 : narrow ? 230 : 280
  const salesGradient = ctx.createLinearGradient(0, 0, 0, gh)
  salesGradient.addColorStop(0, 'rgba(234,88,12,0.24)')
  salesGradient.addColorStop(1, 'rgba(234,88,12,0)')
  const profitGradient = ctx.createLinearGradient(0, 0, 0, gh)
  profitGradient.addColorStop(0, 'rgba(16,185,129,0.22)')
  profitGradient.addColorStop(1, 'rgba(16,185,129,0)')

  const rows  = chartRows.value
  const total = num(salesTotal.value)
  // With only a handful of points, visible markers read better than a bare line.
  // Phones get fewer markers so the lines don't turn into beads.
  const dotRadius = rows.length <= (narrow ? 12 : 24) ? 3 : 0

  const tooltip = print
    ? { enabled: false }
    : {
        backgroundColor: c.ttBg,
        titleColor: c.ttTitle,
        titleFont: { size: 11, weight: '600', family: 'Inter' },
        bodyColor: c.ttBody,
        bodyFont: { size: 12.5, weight: '600', family: 'Inter' },
        footerColor: c.ttTitle,
        footerFont: { size: 10.5, weight: '500', family: 'Inter' },
        footerMarginTop: 6,
        padding: 12, cornerRadius: 10, caretSize: 6,
        borderColor: c.ttBorder, borderWidth: 1,
        displayColors: true, boxWidth: 8, boxHeight: 8, boxPadding: 4,
        callbacks: {
          title: (items) => formatPointTitle(rows[items[0]?.dataIndex]?.date),
          label: (tt) => ` ${tt.dataset.label}: ₱${price(tt.raw)}`,
          footer: (items) => {
            const row = rows[items[0]?.dataIndex]
            if (!row) return ''
            const lines = []
            if (total) lines.push(`${((row.total / total) * 100).toFixed(1)}% of period sales`)
            if (row.total) lines.push(`Margin: ${((row.profit / row.total) * 100).toFixed(1)}%`)
            return lines
          },
        },
      }

  const options = {
    responsive: !print,
    maintainAspectRatio: false,
    animation: print || prefersReducedMotion() ? false : { duration: 800, easing: 'easeOutQuart' },
    interaction: { mode: 'index', intersect: false },
    plugins: { legend: { display: false }, tooltip },
    scales: {
      x: {
        grid: { display: false },
        ticks: {
          color: c.tick,
          font: { size: narrow ? 10 : 11, family: 'Inter' },
          maxRotation: 0,
          autoSkipPadding: narrow ? 8 : 12,
          maxTicksLimit: narrow ? 6 : undefined,
        },
        border: { display: false },
      },
      y: {
        beginAtZero: true,
        grid: { color: c.grid },
        ticks: {
          color: c.tick,
          font: { size: narrow ? 10 : 11, family: 'Inter' },
          maxTicksLimit: narrow ? 5 : undefined,
          // Short labels on phones ("₱12K") so the axis doesn't eat the chart width.
          callback: (v) => '₱' + (narrow ? compact(v) : Number(v).toLocaleString('en-US')),
        },
        border: { display: false },
      },
    },
  }
  if (print) options.devicePixelRatio = 2
  else options.onHover = hoverCursor

  const line = (label, key, color, gradient) => ({
    label,
    data: rows.map((x) => x[key]),
    borderColor: color,
    backgroundColor: gradient,
    borderWidth: 2.5, tension: 0.4, fill: true,
    pointRadius: dotRadius, pointBackgroundColor: color,
    pointHoverRadius: 6, pointHitRadius: narrow ? 22 : 14,
    pointHoverBackgroundColor: color,
    pointHoverBorderColor: '#fff', pointHoverBorderWidth: 2,
  })

  return {
    type: 'line',
    data: {
      labels: rows.map((x) => formatPointLabel(x.date)),
      datasets: [
        line('Sales', 'total', '#EA580C', salesGradient),
        line('Profit', 'profit', '#10b981', profitGradient),
      ],
    },
    plugins: print ? [] : [reportsCrosshairPlugin],
    options,
  }
}

function buildChart() {
  const el = document.getElementById('salesTrendChart')
  if (!el) return

  try {
    if (chartInstance) { chartInstance.destroy(); chartInstance = null }
    const orphan = Chart.getChart(el)
    if (orphan) orphan.destroy()
    legendState.value = {}

    chartWasNarrow = isNarrowViewport()
    chartInstance = new Chart(el, makeChartConfig(el.getContext('2d')))
  } catch (err) {
    console.error('Chart render failed:', err)
  }
}

/* ════════════════════════════════════════════════════════════
   VIEWPORT CHANGES  (rotate phone, resize window, fold / unfold)
   Chart.js resizes the canvas itself; we only rebuild it when the layout
   crosses the phone breakpoint so tick labels switch between long and short.
════════════════════════════════════════════════════════════ */
function onViewportResize() {
  updateStickyTop()
  tipClose()
  clearTimeout(resizeTimer)
  resizeTimer = setTimeout(() => {
    if (isNarrowViewport() !== chartWasNarrow && chartRows.value.length) buildChart()
  }, 180)
}

/* ════════════════════════════════════════════════════════════
   PRINT
   The printout is a dedicated sheet (see .print-sheet). The chart is
   rendered off-screen in a light palette and handed over as an image,
   so it's always legible on paper — even when the app is in dark mode.
════════════════════════════════════════════════════════════ */
const printing      = ref(false)
const printChartImg = ref('')

async function captureChartForPrint() {
  if (!chartRows.value.length) return ''

  const holder = document.createElement('div')
  holder.style.cssText = 'position:fixed;left:-10000px;top:0;width:720px;height:300px;pointer-events:none;'
  const canvas = document.createElement('canvas')
  canvas.width = 720
  canvas.height = 300
  holder.appendChild(canvas)
  document.body.appendChild(holder)

  let img = ''
  let tmp = null
  try {
    tmp = new Chart(canvas, makeChartConfig(canvas.getContext('2d'), { print: true }))
    await new Promise((r) => requestAnimationFrame(r))
    img = tmp.toBase64Image('image/png', 1)
  } catch (err) {
    console.error('Print chart capture failed:', err)
  } finally {
    if (tmp) tmp.destroy()
    holder.remove()
  }
  return img
}

async function printReport() {
  if (printing.value) return
  printing.value = true
  try {
    closePicker()
    tipClose()
    snapAnimation()
    barsReady.value = true
    printGeneratedAt.value = formatStamp()
    printChartImg.value = await captureChartForPrint()
    await nextTick()
    // One extra frame so the image is decoded before the print dialog opens.
    await new Promise((r) => requestAnimationFrame(r))
    window.print()
  } finally {
    printing.value = false
  }
}

onMounted(async () => {
  document.addEventListener('pointerdown', onDocPointer)
  document.addEventListener('keydown', onDocKey)
  window.addEventListener('scroll', onDocScroll, { passive: true, capture: true })
  window.addEventListener('resize', onViewportResize)
  window.addEventListener('orientationchange', onViewportResize)
  await nextTick()
  updateStickyTop()
  await loadReports()
  // Rebuild the chart when the app theme toggles so its colours follow.
  themeObserver = new MutationObserver(() => buildChart())
  themeObserver.observe(document.documentElement, { attributes: true, attributeFilter: ['data-theme'] })
})

onBeforeUnmount(() => {
  requestSeq++
  cancelAnimationFrame(animFrame)
  clearTimeout(resizeTimer)
  clearTimeout(tipTimer)
  document.removeEventListener('pointerdown', onDocPointer)
  document.removeEventListener('keydown', onDocKey)
  window.removeEventListener('scroll', onDocScroll, { passive: true, capture: true })
  window.removeEventListener('resize', onViewportResize)
  window.removeEventListener('orientationchange', onViewportResize)
  if (themeObserver) themeObserver.disconnect()
  if (chartInstance) chartInstance.destroy()
})
</script>

<!-- ══════════════════════════════════════════════════════
     SCOPED styles — component layout only.

     The card system (surface, border, radius, shadow, header icon chips,
     KPI tiles, segmented controls, heatmap, tooltip) mirrors the Home
     dashboard so both pages look like one product.

     Breakpoints used below:
       ≥1500px  large screens (roomier side padding)
       ≤1100px  tablet landscape (summary → 2 cols, inventory under the mix, tighter shell bleed)
       ≤860px   tablet portrait (heatmap detail goes under the heatmap)
       ≤700px   phone (compact sticky bar, bottom-sheet picker, stacked cards, edge-to-edge layout)
       ≤480px   small phone (hero stacks, heat strip becomes a list)
══════════════════════════════════════════════════════ -->
<style scoped>
.reports {
  /* ── local aliases → global tokens ── */
  --rp-bg:             var(--c-bg);
  --rp-surface:        var(--c-surface);
  --rp-surface-raised: var(--c-surface-raised);
  --rp-surface-sunken: var(--c-surface-sunken);
  --rp-border:         var(--c-border);
  --rp-border-strong:  var(--c-border-strong);
  --rp-text-primary:   var(--c-text-primary);
  --rp-text-secondary: var(--c-text-secondary);
  --rp-text-muted:     var(--c-text-muted);
  --rp-text-faint:     var(--c-text-faint);
  /* Brand orange from Layout.vue: same accent the Home page uses */
  --rp-accent:         var(--brand, var(--c-accent));
  --rp-accent-soft:    var(--brand-soft, var(--c-accent-soft));
  --rp-accent-border:  var(--brand-border, var(--c-accent-border));
  /* Same card shadows as Home */
  --rp-shadow:         0 1px 2px rgba(28,18,10,.04), 0 8px 24px -14px rgba(28,18,10,.14);
  --rp-shadow-lg:      0 2px 4px rgba(28,18,10,.05), 0 16px 36px -16px rgba(28,18,10,.22);

  --rp-green:       #10b981;
  --rp-green-soft:  rgba(16,185,129,0.12);
  --rp-blue:        #3b82f6;
  --rp-violet:      #8b5cf6;
  --rp-red:         #f43f5e;
  --rp-red-soft:    rgba(244,63,94,0.12);
  --rp-amber:       #f59e0b;
  --rp-amber-soft:  rgba(245,158,11,0.14);

  --rp-green-icon:  #D1FAE5;
  --rp-blue-icon:   #DBEAFE;
  --rp-violet-icon: #EDE9FE;
  --rp-red-icon:    #FFE4E6;
  --rp-amber-icon:  #FEF3C7;

  --rp-ease: cubic-bezier(.16, 1, .3, 1);
  --radius: 14px;

  /* ── SPACE TUNING (same values as the Home page) ───────────
     The app shell (Layout.vue) adds its own padding around every page.
     --bleed-x / --bleed-y let this page reclaim part of that padding
     (left, right and top) on EVERY screen size; each breakpoint below sets
     its own values. --rp-pad-x is the page's own inner side padding.
     Raise a bleed value to push content closer to the edge; lower it (or set
     it to 0px) if content ever touches the sidebar, top bar or screen edge.

     IMPORTANT: do NOT add `max-width: 100%` to .reports. It caps the width at
     the shell's content box, so the negative right margin below can no longer
     stretch the page and a strip on the right is left empty. */
  --bleed-x: 30px;
  --bleed-y: 26px;
  --rp-gap: 12px;
  --rp-pad-x: 24px;

  min-height: 100%;
  background: var(--rp-bg);
  padding: 16px max(var(--rp-pad-x), env(safe-area-inset-right)) 40px max(var(--rp-pad-x), env(safe-area-inset-left));
  margin: calc(-1 * var(--bleed-y)) calc(-1 * var(--bleed-x)) 0;
  font-family: 'Inter', system-ui, sans-serif;
  display: flex; flex-direction: column; gap: var(--rp-gap);
  transition: background-color 0.22s ease;
  -webkit-font-smoothing: antialiased;
  /* `clip` (not `hidden`) so nothing can cause sideways scroll on phones
     WITHOUT breaking the sticky period bar. */
  overflow-x: clip;
  -webkit-text-size-adjust: 100%;
}

html[data-theme="dark"] .reports {
  --rp-green-icon:  rgba(16,185,129,0.18);
  --rp-blue-icon:   rgba(59,130,246,0.18);
  --rp-violet-icon: rgba(139,92,246,0.2);
  --rp-red-icon:    rgba(244,63,94,0.18);
  --rp-amber-icon:  rgba(245,158,11,0.18);
  --rp-green-soft:  rgba(16,185,129,0.16);
  --rp-red-soft:    rgba(244,63,94,0.16);
  --rp-amber-soft:  rgba(245,158,11,0.16);
  --rp-shadow:      0 1px 2px rgba(0,0,0,.3), 0 12px 32px -14px rgba(0,0,0,.55);
  --rp-shadow-lg:   0 2px 4px rgba(0,0,0,.35), 0 20px 44px -16px rgba(0,0,0,.7);
}

/* Visible keyboard focus everywhere */
.reports button:focus-visible,
.reports select:focus-visible,
.reports a:focus-visible,
.reports input:focus-visible,
.reports [tabindex]:focus-visible { outline: 2px solid var(--rp-accent); outline-offset: 2px; }

/* Snappier taps on touch screens (no 300ms delay / double-tap zoom on controls) */
.reports button { touch-action: manipulation; -webkit-tap-highlight-color: transparent; }

/* Print sheet — hidden on screen */
.print-sheet { display: none; }

/* ── PAGE HEADER (same orange heading treatment as the Home greeting) ── */
.page-header { display: flex; align-items: flex-end; justify-content: space-between; flex-wrap: wrap; gap: 14px; padding: 2px 2px 0; }
.page-heading { min-width: 0; }
.page-title {
  margin: 0;
  font-size: clamp(19px, 2.1vw, 25px);
  font-weight: 800;
  letter-spacing: -.025em;
  line-height: 1.15;
  color: #000000;
}
.page-updated { display: none; margin: 4px 0 0; font-size: 11.5px; font-weight: 600; color: var(--rp-text-muted); }
.chip { font-size: 10.5px; font-weight: 700; letter-spacing: .02em; padding: 2px 10px; border-radius: 20px; white-space: nowrap; }
.chip--live { color: var(--rp-green); background: var(--rp-green-soft); border: 1px solid rgba(16,185,129,.28); }
.chip--muted { color: var(--rp-text-secondary); background: var(--rp-surface-raised); border: 1px solid var(--rp-border); }
.chip--accent { color: var(--rp-accent); background: var(--rp-accent-soft); border: 1px solid var(--rp-accent-border); }

/* ── EXPORT BUTTONS ── */
.report-toolbar { display: flex; align-items: center; gap: 8px; flex-wrap: nowrap; }
.report-toolbar--header { display: none; } /* phones only */
.rt-btn {
  display: inline-flex; align-items: center; justify-content: center; gap: 8px;
  height: 36px;
  border: 1px solid var(--rp-border-strong);
  background: var(--rp-surface-sunken);
  color: var(--rp-text-secondary);
  font-family: inherit; font-size: 13px; font-weight: 600; white-space: nowrap;
  padding: 0 15px; border-radius: 10px; cursor: pointer;
  transition: background-color .16s ease, border-color .16s ease, color .16s ease;
}
.rt-btn i { font-size: 12px; }
.rt-btn:hover:not(:disabled) { background: var(--rp-surface-raised); border-color: var(--rp-accent-border); color: var(--rp-text-primary); }
.rt-btn:disabled { opacity: .6; cursor: default; }
.rt-btn--primary { background: var(--rp-accent); border-color: var(--rp-accent); color: #fff; }
.rt-btn--primary:hover:not(:disabled) { background: var(--rp-accent); border-color: var(--rp-accent); color: #fff; filter: brightness(1.08); }

/* ── PERIOD BAR (sticky at the very top while scrolling) ──
   The soft halo (first box-shadow) is the page colour, so content scrolling
   underneath is hidden around the bar instead of peeking out beside it. */
.period-bar {
  position: sticky; top: 0; z-index: 30;
  display: flex; align-items: center; gap: 12px; flex-wrap: wrap;
  padding: 10px 12px;
  background: var(--rp-surface);
  border: 1px solid var(--rp-border);
  border-radius: var(--radius);
  box-shadow: 0 0 0 8px var(--rp-bg), var(--rp-shadow);
}
.period-nav { display: flex; align-items: center; gap: 6px; }
.period-end { margin-left: auto; display: flex; align-items: center; gap: 14px; }
.period-status { display: flex; align-items: center; }
.period-status-text { font-size: 12px; font-weight: 600; color: var(--rp-text-muted); white-space: nowrap; }
.period-status-text--busy { color: var(--rp-accent); }

/* ── segmented control (same as Home) ── */
.seg {
  display: inline-flex; gap: 2px; padding: 3px;
  background: var(--rp-surface-sunken);
  border: 1px solid var(--rp-border);
  border-radius: 11px;
}
.seg-btn {
  border: none; background: transparent; cursor: pointer;
  font-family: inherit; font-size: 12px; font-weight: 600;
  color: var(--rp-text-muted);
  padding: 6px 12px; border-radius: 8px; white-space: nowrap;
  transition: background-color .2s ease, color .2s ease, box-shadow .2s ease;
}
.seg-btn:hover:not(.seg-btn--active):not(:disabled) { color: var(--rp-text-primary); }
.seg-btn--active { background: var(--rp-accent); color: #fff; box-shadow: 0 2px 8px -2px color-mix(in srgb, var(--rp-accent) 60%, transparent); }
.seg-btn:disabled { opacity: .4; cursor: not-allowed; }
.seg--sm .seg-btn { padding: 5px 11px; font-size: 11.5px; }

.icon-btn {
  width: 36px; height: 36px; border-radius: 10px; cursor: pointer; flex-shrink: 0;
  display: inline-flex; align-items: center; justify-content: center;
  border: 1px solid var(--rp-border-strong);
  background: var(--rp-surface-sunken);
  color: var(--rp-text-secondary);
  font-size: 12px;
  transition: background-color .16s ease, border-color .16s ease, color .16s ease;
}
.icon-btn:hover:not(:disabled) { border-color: var(--rp-accent-border); color: var(--rp-text-primary); background: var(--rp-surface-raised); }
.icon-btn:disabled { opacity: .4; cursor: not-allowed; }

/* ── CALENDAR PICKER ── */
.picker { position: relative; }
.picker-backdrop { display: none; }
.pk-grab { display: none; }
.picker-trigger {
  display: inline-flex; align-items: center; gap: 10px;
  height: 36px; min-width: 200px; padding: 0 12px 0 13px;
  border: 1.5px solid var(--rp-border-strong);
  background: var(--rp-surface);
  border-radius: 11px;
  font-family: inherit; font-size: 13.5px; font-weight: 700;
  color: var(--rp-text-primary);
  cursor: pointer;
  transition: border-color .15s ease, box-shadow .15s ease, background-color .15s ease;
}
.picker-trigger > span { flex: 1; text-align: left; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; min-width: 0; }
.picker-ico { font-size: 13px; color: var(--rp-accent); }
.picker-caret { font-size: 10px; color: var(--rp-text-muted); transition: transform .22s var(--rp-ease); }
.picker-trigger:hover { border-color: var(--rp-accent-border); background: var(--rp-surface-raised); }
.picker-trigger--open { border-color: var(--rp-accent); box-shadow: 0 0 0 3px var(--rp-accent-soft); }
.picker-trigger--open .picker-caret { transform: rotate(180deg); }

/* Compact dropdown: narrower, tighter padding / spacing, and it never grows taller
   than the screen (scrolls inside itself as a last resort). */
.picker-pop {
  position: absolute; top: calc(100% + 6px); left: 0; z-index: 40;
  width: 272px; max-width: calc(100vw - 32px);
  max-height: calc(100vh - 120px); overflow-y: auto; overscroll-behavior: contain;
  padding: 10px;
  background: var(--rp-surface);
  border: 1px solid var(--rp-border-strong);
  border-radius: 16px;
  box-shadow: 0 24px 48px -18px rgba(0,0,0,.5), 0 4px 14px rgba(0,0,0,.14);
  transform-origin: top left;
  scrollbar-width: thin;
}
.pop-enter-active, .pop-leave-active { transition: opacity .16s ease, transform .2s var(--rp-ease); }
.pop-enter-from, .pop-leave-to { opacity: 0; transform: translateY(-6px) scale(.97); }

/* One / Range switch inside the dropdown: full width, equal halves */
.pk-span { display: flex; width: 100%; margin-bottom: 8px; }
.pk-span .seg-btn { flex: 1; text-align: center; padding: 5px 6px; font-size: 12px; }

/* Range picker: From → To boxes + hint */
.pk-range { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 6px; margin-bottom: 6px; }
.pk-range-box {
  min-width: 0; padding: 5px 9px;
  border: 1px solid var(--rp-border); border-radius: 9px;
  background: var(--rp-surface-sunken);
  transition: border-color .15s ease, box-shadow .15s ease;
}
.pk-range-box span { display: block; font-size: 9.5px; font-weight: 700; letter-spacing: .05em; text-transform: uppercase; color: var(--rp-text-faint); }
.pk-range-box strong { display: block; margin-top: 1px; font-size: 12.5px; font-weight: 700; color: var(--rp-text-primary); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.pk-range-box--active { border-color: var(--rp-accent); box-shadow: 0 0 0 3px var(--rp-accent-soft); }
.pk-hint { margin: 0 0 8px; font-size: 11.5px; line-height: 1.35; font-weight: 600; color: var(--rp-text-muted); }
.pk-limit { font-size: 11px; font-weight: 600; color: var(--rp-text-faint); }

.pk-head { display: flex; align-items: center; justify-content: space-between; gap: 6px; margin-bottom: 8px; }
.pk-nav {
  width: 28px; height: 28px; flex-shrink: 0; border-radius: 9px; cursor: pointer;
  display: inline-flex; align-items: center; justify-content: center;
  border: 1px solid transparent; background: var(--rp-surface-sunken);
  color: var(--rp-text-secondary); font-size: 10.5px;
  transition: background-color .15s ease, color .15s ease, border-color .15s ease;
}
.pk-nav:hover:not(:disabled) { background: var(--rp-accent-soft); color: var(--rp-accent); border-color: var(--rp-accent-border); }
.pk-nav:disabled { opacity: .35; cursor: not-allowed; }
.pk-nav--hide { visibility: hidden; }
.pk-title {
  flex: 1; display: inline-flex; align-items: center; justify-content: center; gap: 7px;
  height: 28px; border: none; border-radius: 9px; background: transparent; cursor: pointer;
  font: inherit; font-size: 13.5px; font-weight: 800; letter-spacing: -.01em;
  color: var(--rp-text-primary);
  transition: background-color .15s ease;
}
.pk-title i { font-size: 9px; color: var(--rp-text-muted); }
.pk-title:hover:not(:disabled) { background: var(--rp-surface-raised); }
.pk-title:disabled { cursor: default; }

.pk-days { display: grid; grid-template-columns: repeat(7, minmax(0, 1fr)); gap: 2px; }
.pk-dow { text-align: center; padding: 2px 0 4px; font-size: 10px; font-weight: 700; letter-spacing: .04em; text-transform: uppercase; color: var(--rp-text-faint); }
.pk-blank { display: block; }
.pk-day {
  position: relative; height: 31px; min-width: 0; padding: 0;
  border: 1px solid transparent; border-radius: 9px; background: transparent; cursor: pointer;
  font: inherit; font-size: 12.5px; font-weight: 600; font-variant-numeric: tabular-nums;
  color: var(--rp-text-primary);
  transition: background-color .14s ease, color .14s ease, border-color .14s ease, transform .14s var(--rp-ease);
}

.pk-grid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 5px; }
.pk-cell {
  position: relative; height: 38px; padding: 0;
  border: 1px solid transparent; border-radius: 10px; background: transparent; cursor: pointer;
  font: inherit; font-size: 13px; font-weight: 700; font-variant-numeric: tabular-nums;
  color: var(--rp-text-primary);
  transition: background-color .14s ease, color .14s ease, border-color .14s ease, transform .14s var(--rp-ease);
}

.pk-day:hover:not(:disabled):not(.pk-on),
.pk-cell:hover:not(:disabled):not(.pk-on) { background: var(--rp-accent-soft); color: var(--rp-accent); transform: scale(1.05); }
.pk-day:disabled, .pk-cell:disabled { opacity: .28; cursor: not-allowed; }
.pk-today { border-color: var(--rp-accent-border); color: var(--rp-accent); }
.pk-today::after {
  content: ''; position: absolute; bottom: 3px; left: 50%; width: 4px; height: 4px; margin-left: -2px;
  border-radius: 50%; background: var(--rp-accent);
}
.pk-on { background: var(--rp-accent); border-color: var(--rp-accent); color: #fff; box-shadow: 0 6px 14px -6px var(--rp-accent); }
.pk-on::after { background: #fff; }
/* Range band: soft fill between the two end days / months */
.pk-mid { background: var(--rp-accent-soft); border-radius: 6px; color: var(--rp-text-primary); }
.pk-edge-s { border-top-right-radius: 4px; border-bottom-right-radius: 4px; }
.pk-edge-e { border-top-left-radius: 4px; border-bottom-left-radius: 4px; }

.pk-foot { display: flex; align-items: center; justify-content: space-between; gap: 8px; margin-top: 8px; padding-top: 6px; border-top: 1px solid var(--rp-border); }
.pk-link {
  display: inline-flex; align-items: center; gap: 6px; border: none; background: transparent; cursor: pointer;
  font: inherit; font-size: 12px; font-weight: 700; color: var(--rp-accent);
  padding: 4px 8px; border-radius: 8px;
  transition: background-color .15s ease;
}
.pk-link i { font-size: 11px; }
.pk-link:hover:not(:disabled) { background: var(--rp-accent-soft); }
.pk-link:disabled { opacity: .4; cursor: default; }
.pk-link--muted { color: var(--rp-text-muted); }
.pk-link--muted:hover:not(:disabled) { background: var(--rp-surface-raised); color: var(--rp-text-primary); }

.link-btn {
  border: none; background: transparent; cursor: pointer;
  font-family: inherit; font-size: 12.5px; font-weight: 700;
  color: var(--rp-accent); padding: 5px 9px; border-radius: 8px;
  transition: background-color .15s ease;
}
.link-btn:hover { background: var(--rp-accent-soft); }
.link-btn--block { display: block; width: 100%; margin-top: 12px; text-align: center; }

/* ── NOTICE ── */
.notice {
  display: flex; align-items: center; gap: 10px; flex-wrap: wrap;
  padding: 12px 14px; border-radius: 12px;
  font-size: 13px; font-weight: 600; color: var(--rp-red);
  background: var(--rp-red-soft);
  border: 1px solid rgba(244,63,94,0.28);
}
.notice span { flex: 1; min-width: 200px; }

/* ── BODY ── */
.report-body { display: flex; flex-direction: column; gap: var(--rp-gap); transition: opacity .2s ease; min-width: 0; }
.report-body.is-loading { opacity: .7; pointer-events: none; }

.section { display: flex; flex-direction: column; gap: 10px; min-width: 0; }
.section-title { font-size: 14.5px; font-weight: 700; color: var(--rp-text-primary); margin: 0; letter-spacing: -.015em; }

/* ── SUMMARY ──
   4-column grid: the hero card spans 2 columns × 2 rows on the left and the
   four KPI cards tile 2 × 2 beside it. The KPI cards use the same tinted
   gradient + icon chip as the Home dashboard. Every card is a size container so
   the numbers scale with their card and always stay on ONE line. */
.summary-grid { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: var(--rp-gap); }

.stat {
  --k: var(--rp-accent); --k-soft: var(--rp-accent-soft);
  display: flex; align-items: center; gap: 12px;
  background: linear-gradient(135deg, var(--k-soft), transparent 75%), var(--rp-surface);
  border: 1px solid color-mix(in srgb, var(--k) 24%, var(--rp-border));
  border-radius: var(--radius);
  box-shadow: var(--rp-shadow);
  padding: 12px 14px;
  min-width: 0;
  transition: box-shadow .25s var(--rp-ease), border-color .25s ease;
}
.stat--orange { --k: #fb923c; --k-soft: rgba(251,146,60,.14); }
.stat--blue   { --k: #3b82f6; --k-soft: rgba(59,130,246,.12); }
.stat--violet { --k: #8b5cf6; --k-soft: rgba(139,92,246,.13); }
.stat--green  { --k: #10b981; --k-soft: rgba(16,185,129,.12); }
.stat--tip { cursor: default; }
.stat--hero {
  grid-column: span 2; grid-row: span 2;
  flex-direction: column; align-items: stretch; justify-content: space-between; gap: 18px;
  padding: 18px 20px;
}
.hero-cols { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); gap: 24px; }
.hero-col  { display: flex; flex-direction: column; gap: 6px; min-width: 0; container-type: inline-size; }
.hero-col--tip { cursor: default; border-radius: 10px; }
.hero-col--profit { padding-left: 24px; border-left: 1px solid var(--rp-accent-border); }

.stat-icon {
  width: 42px; height: 42px; border-radius: 12px; flex-shrink: 0;
  display: flex; align-items: center; justify-content: center; font-size: 17px;
  color: var(--k);
  background: color-mix(in srgb, var(--k) 16%, var(--rp-surface));
  box-shadow: inset 0 0 0 1px color-mix(in srgb, var(--k) 22%, transparent);
}

.stat-body  { flex: 1; display: flex; flex-direction: column; gap: 3px; min-width: 0; container-type: inline-size; }
.stat-label { margin: 0; font-size: 12px; font-weight: 600; color: var(--rp-text-secondary); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }

/* One line, always. The font scales with the card width (cqw) and any
   extreme overflow falls back to an ellipsis (full value shows in the tooltip). */
.stat-value {
  margin: 0; font-size: 22px; font-weight: 800; color: var(--rp-text-primary);
  letter-spacing: -.03em; line-height: 1.15;
  white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
  font-variant-numeric: tabular-nums;
}
.stat-body .stat-value { font-size: clamp(17px, 10cqw, 22px); }
.stat-value--text { font-size: 17px; letter-spacing: -.015em; }
.stat-body .stat-value--text { font-size: clamp(15px, 7.5cqw, 19px); }
.hero-col .stat-value--xl { font-size: clamp(20px, 10.5cqw, 34px); color: var(--rp-accent); }
.hero-col .stat-value--green { color: var(--rp-green); }
.stat-sub  { margin: 0; font-size: 11px; color: var(--rp-text-muted); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.stat-note { margin: 0; font-size: 12px; color: var(--rp-text-muted); }

.trend-line { display: flex; align-items: center; gap: 8px; margin: 2px 0 0; font-size: 12.5px; color: var(--rp-text-muted); font-weight: 600; flex-wrap: wrap; }
.trend-badge {
  font-size: 11px; font-weight: 700; padding: 2px 7px; border-radius: 20px;
  display: inline-flex; align-items: center; gap: 4px; cursor: default;
}
.trend-badge i { font-size: 9.5px; }
.trend-badge.up   { color: var(--rp-green); background: var(--rp-green-soft); }
.trend-badge.down { color: var(--rp-red);   background: var(--rp-red-soft); }
.trend-badge.flat { color: var(--rp-text-muted); background: var(--rp-surface-raised); }

.margin-meter { display: flex; flex-direction: column; gap: 8px; padding-top: 14px; border-top: 1px solid var(--rp-accent-border); }
.margin-head { display: flex; align-items: baseline; justify-content: space-between; font-size: 12px; font-weight: 600; color: var(--rp-text-secondary); }
.margin-head strong { font-size: 14px; font-weight: 800; color: var(--rp-text-primary); font-variant-numeric: tabular-nums; }
/* Progress tracks are the hover / tap target: soft ring on hover, normal cursor */
.margin-track, .coverage-track { position: relative; cursor: default; transition: box-shadow .2s ease; }
.margin-track { height: 8px; border-radius: 8px; background: var(--rp-surface-sunken); box-shadow: inset 0 1px 2px rgba(28,18,10,.08); overflow: hidden; }
.margin-fill { height: 100%; border-radius: 8px; background: linear-gradient(90deg, #059669, var(--rp-green)); transition: width 1.1s var(--rp-ease); }

/* ── CARDS (same as Home: 14px radius, soft shadow, icon chip in the header) ── */
.card {
  position: relative;
  background: var(--rp-surface);
  border: 1px solid var(--rp-border);
  border-radius: var(--radius);
  box-shadow: var(--rp-shadow);
  padding: 14px 16px;
  min-width: 0;
  transition: box-shadow .25s var(--rp-ease), border-color .25s ease;
}
.card-head { display: flex; align-items: flex-start; justify-content: space-between; gap: 12px; flex-wrap: wrap; margin-bottom: 10px; }
.card-head-l { display: flex; align-items: center; gap: 10px; min-width: 0; flex: 1 1 220px; }
.card-head-l > div { min-width: 0; }
.card-icon {
  width: 32px; height: 32px; border-radius: 10px; flex-shrink: 0;
  display: flex; align-items: center; justify-content: center; font-size: 13px;
  color: var(--rp-accent); background: var(--rp-accent-soft);
  box-shadow: inset 0 0 0 1px var(--rp-accent-border);
}
.card-icon--violet { color: var(--rp-violet); background: rgba(139,92,246,.12); box-shadow: inset 0 0 0 1px rgba(139,92,246,.24); }
.card-icon--amber  { color: #ca8a04;          background: rgba(234,179,8,.15);  box-shadow: inset 0 0 0 1px rgba(234,179,8,.3); }
.card-title { font-size: 14.5px; font-weight: 700; color: var(--rp-text-primary); margin: 0; letter-spacing: -.015em; }
.card-sub   { margin: 2px 0 0; font-size: 12px; color: var(--rp-text-muted); line-height: 1.45; }

/* Show the right interaction hint for the device */
.hint-touch { display: none; }
@media (hover: none) {
  .hint-pointer { display: none; }
  .hint-touch { display: inline; }
}

/* ── TREND CHART ── */
.legend-row { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
.legend-chip {
  display: flex; align-items: center; gap: 6px;
  font-family: inherit; font-size: 12px; font-weight: 600;
  color: var(--rp-text-secondary);
  background: var(--rp-surface-raised);
  border: 1px solid var(--rp-border);
  border-radius: 20px; padding: 5px 12px 5px 9px;
  cursor: pointer;
  transition: opacity .18s ease, border-color .18s ease;
}
.legend-chip:hover { border-color: var(--rp-accent-border); }
.legend-chip--off { opacity: .45; }
.legend-dot { width: 8px; height: 8px; border-radius: 50%; }
.legend-chip--orange .legend-dot { background: var(--rp-accent); }
.legend-chip--green .legend-dot  { background: var(--rp-green); }

.chart-area { position: relative; width: 100%; height: 300px; }
.chart-empty {
  position: absolute; inset: 0; margin: 0;
  display: flex; flex-direction: column; gap: 10px; align-items: center; justify-content: center;
  font-size: 13px; color: var(--rp-text-muted); pointer-events: none;
}
.chart-empty i { font-size: 22px; color: var(--rp-text-faint); }

/* ── HEATMAP (busiest days / months) ── */
.heat-layout { display: grid; grid-template-columns: minmax(0, 1.3fr) minmax(0, 1fr); gap: 16px; align-items: start; }

.heat { --lv: 249,115,22; display: grid; gap: 5px; min-width: 0; }
/* Transactions view is blue so it reads as a different measure from sales (orange) */
.heat--tx { --lv: 59,130,246; }
.heat--month, .heat--day { grid-template-columns: repeat(7, minmax(0, 1fr)); }
.heat--year { grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 8px; }
.heat--hour { grid-template-columns: repeat(6, minmax(0, 1fr)); gap: 6px; }

.heat-dow { text-align: center; font-size: 11px; font-weight: 600; letter-spacing: .04em; color: var(--rp-text-faint); padding-bottom: 2px; }

.heat-cell {
  display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 2px;
  min-width: 0; padding: 4px 2px;
  border: 1px solid transparent; border-radius: 8px; cursor: pointer;
  font: inherit; font-size: 12px; font-weight: 600; font-variant-numeric: tabular-nums;
  color: var(--rp-text-secondary);
  transition: transform .15s var(--rp-ease), border-color .15s ease, box-shadow .15s ease, background-color .3s ease;
}
.heat--month .heat-cell { aspect-ratio: 1.6; }
.heat--day .heat-cell   { min-height: 92px; gap: 3px; }
.heat--year .heat-cell  { min-height: 66px; gap: 3px; }
.heat--hour .heat-cell  { min-height: 58px; gap: 3px; }
.heat-cell:disabled { cursor: default; opacity: .35; }
.heat-cell--today { border-color: var(--rp-text-secondary); }
.heat-cell--sel { border-color: rgb(var(--lv)); box-shadow: 0 0 0 3px rgba(var(--lv), .28); color: var(--rp-text-primary); }
/* ★ marks the busiest cell for the metric that is selected */
.heat-cell--peak { position: relative; }
.heat-cell--peak::after { content: '★'; position: absolute; top: 3px; right: 5px; font-size: 10px; line-height: 1; color: currentColor; }

/* Long ranges (100+ days): smaller cells so a year still fits comfortably */
.heat--dense { gap: 4px; }
/* Range of several years: 6 months per row */
.heat--year.heat--dense { grid-template-columns: repeat(6, minmax(0, 1fr)); gap: 5px; }
.heat--year.heat--dense .heat-cell { min-height: 54px; }
.heat--month.heat--dense .heat-cell { aspect-ratio: 1.9; border-radius: 7px; font-size: 11px; }
.hc-mon { font-size: 8.5px; font-weight: 800; letter-spacing: .05em; text-transform: uppercase; line-height: 1; opacity: .85; }

.hc-dow   { font-size: 11px; font-weight: 600; letter-spacing: .03em; opacity: .85; }
.hc-num   { font-size: 20px; font-weight: 800; letter-spacing: -.03em; line-height: 1; }
.hc-month { font-size: 13px; font-weight: 700; letter-spacing: -.01em; }
.hc-hour  { font-size: 12px; font-weight: 700; letter-spacing: -.01em; }
.hc-amt   { font-size: 11px; font-weight: 600; opacity: .9; white-space: nowrap; }

/* Same shading ramp as the Home heatmap */
.lv0 { background: var(--rp-surface-sunken); }
.lv1 { background: rgba(var(--lv), .14); }
.lv2 { background: rgba(var(--lv), .28); }
.lv3 { background: rgba(var(--lv), .48); color: var(--rp-text-primary); }
.lv4 { background: rgba(var(--lv), .72); color: var(--rp-text-primary); }

.heat-scale { grid-column: 1 / -1; display: flex; align-items: center; justify-content: flex-end; gap: 4px; margin-top: 8px; font-size: 11px; color: var(--rp-text-muted); }
.heat-scale i { width: 14px; height: 14px; border-radius: 4px; display: block; }
.heat-scale span:first-child { margin-right: 3px; }
.heat-scale span:last-child { margin-left: 3px; }

.heat-day { padding: 12px 14px; background: var(--rp-surface-raised); border: 1px solid var(--rp-border); border-radius: var(--radius); min-width: 0; }
.heat-day-head { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; min-height: 28px; }
.heat-day-title { margin: 0; font-size: 13.5px; font-weight: 700; color: var(--rp-text-primary); }
.heat-day-head .link-btn { margin-left: auto; }
.heat-day-value { margin: 4px 0 8px; font-size: 20px; font-weight: 800; color: var(--rp-text-primary); letter-spacing: -.035em; font-variant-numeric: tabular-nums; overflow-wrap: anywhere; }
.heat-muted { margin: 0; font-size: 12.5px; color: var(--rp-text-muted); }

.split-bar { display: flex; gap: 3px; height: 10px; border-radius: 10px; overflow: hidden; }
.split-seg { display: block; height: 100%; cursor: default; transition: width 1s var(--rp-ease), filter .2s ease; }
.split-seg--profit { background: linear-gradient(90deg, #059669, var(--rp-green)); border-radius: 10px 3px 3px 10px; }
.split-seg--cost { background: linear-gradient(90deg, #ca8a04, #facc15); border-radius: 3px 10px 10px 3px; }
.split-legend { display: flex; gap: 16px; margin-top: 9px; font-size: 11.5px; color: var(--rp-text-muted); flex-wrap: wrap; }
.split-legend span { display: inline-flex; align-items: center; gap: 6px; }
.sl { width: 8px; height: 8px; border-radius: 50%; display: block; }
.sl--profit { background: var(--rp-green); }
.sl--cost { background: #eab308; }

.facts { margin: 8px 0 0; border-top: 1px solid var(--rp-border); }
.facts > div { display: flex; justify-content: space-between; gap: 10px; padding: 4px 0; border-bottom: 1px solid var(--rp-border); }
.facts > div:last-child { border-bottom: none; padding-bottom: 0; }
.facts dt { font-size: 12px; color: var(--rp-text-muted); }
.facts dd { margin: 0; font-size: 12.5px; font-weight: 700; color: var(--rp-text-primary); font-variant-numeric: tabular-nums; text-align: right; }
.facts dd.pos { color: var(--rp-green); }
.facts dd.neg { color: var(--rp-red); }

.heat-note { display: flex; align-items: center; gap: 8px; margin: 12px 0 0; font-size: 12.5px; color: var(--rp-text-muted); }
.heat-note--warn { margin: 0 0 14px; padding: 10px 12px; border-radius: 10px; color: var(--rp-amber); background: var(--rp-amber-soft); font-weight: 600; }

/* ── WHERE SALES COME FROM + INVENTORY ── */
.content-grid { display: grid; grid-template-columns: minmax(0, 1.7fr) minmax(0, 1fr); gap: var(--rp-gap); align-items: start; }

.mix { container-type: inline-size; display: flex; flex-direction: column; gap: 14px; }
.mix-insight { display: flex; align-items: flex-start; gap: 10px; margin: 0; padding: 8px 12px; border-radius: 10px; background: var(--rp-accent-soft); border: 1px solid var(--rp-accent-border); font-size: 12.5px; font-weight: 600; line-height: 1.5; color: var(--rp-text-secondary); }
.mix-insight i { margin-top: 3px; font-size: 12px; color: var(--rp-accent); }
.mix-body { display: grid; grid-template-columns: 200px minmax(0, 1fr); gap: 24px; align-items: start; }
@container (max-width: 520px) { .mix-body { grid-template-columns: minmax(0, 1fr); } .donut { margin: 0 auto; position: relative; top: auto; width: min(240px, 100%); } }

.donut { position: sticky; top: 16px; width: 200px; max-width: 100%; aspect-ratio: 1; }
.donut svg { display: block; width: 100%; height: 100%; overflow: visible; }
.donut-track { fill: none; stroke: var(--rp-surface-sunken); stroke-width: 22; }
.donut-seg { fill: none; stroke-width: 22; stroke-linecap: butt; cursor: pointer; outline: none; transition: stroke-dasharray 1s var(--rp-ease), stroke-width .2s ease, opacity .2s ease; }
.donut-seg:focus-visible { stroke-width: 28; }
.donut-seg.is-on { stroke-width: 28; }
.donut-seg.is-dim { opacity: .28; }
.donut-center { position: absolute; inset: 0; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 2px; padding: 0 46px; text-align: center; pointer-events: none; }
.donut-center strong { font-size: 20px; font-weight: 800; color: var(--rp-text-primary); letter-spacing: -.03em; font-variant-numeric: tabular-nums; }
.dc-name { max-width: 100%; font-size: 12px; font-weight: 600; color: var(--rp-text-secondary); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.dc-sub { font-size: 11px; color: var(--rp-text-muted); line-height: 1.3; }

.mix-list { list-style: none; margin: 0; padding: 0; display: flex; flex-direction: column; gap: 2px; min-width: 0; }
.mix-list--all { max-height: 460px; overflow-y: auto; padding-right: 4px; scrollbar-width: thin; -webkit-overflow-scrolling: touch; overscroll-behavior: contain; }
.mix-list li { border: 1px solid transparent; border-radius: 10px; transition: background-color .2s ease, border-color .2s ease; }
.mix-list li.mix-item--sel { background: var(--rp-accent-soft); border-color: var(--rp-accent-border); }
.mix-row { display: flex; flex-direction: column; gap: 8px; width: 100%; padding: 8px 10px; border: none; border-radius: 10px; background: transparent; font: inherit; color: inherit; text-align: left; cursor: pointer; transition: background-color .2s ease; }
.mix-row:hover { background: var(--rp-surface-raised); }
.mix-row--on { background: var(--rp-surface-raised); }
.mix-top { display: flex; align-items: center; gap: 10px; min-width: 0; }
.mix-dot { width: 10px; height: 10px; border-radius: 50%; flex-shrink: 0; }
.mix-name { flex: 1; min-width: 0; font-size: 12.5px; font-weight: 600; color: var(--rp-text-primary); overflow-wrap: anywhere; }
.mix-amt { font-size: 12px; color: var(--rp-text-muted); white-space: nowrap; font-variant-numeric: tabular-nums; }
.mix-pct { width: 48px; text-align: right; font-size: 12.5px; font-weight: 700; color: var(--rp-text-secondary); font-variant-numeric: tabular-nums; flex-shrink: 0; }
.mix-bar { display: block; height: 6px; border-radius: 6px; background: var(--rp-surface-sunken); overflow: hidden; }
.mix-bar-fill { display: block; height: 100%; width: 0; border-radius: 6px; transition: width 1.1s var(--rp-ease); }
.mix-detail { display: grid; grid-template-columns: repeat(auto-fit, minmax(96px, 1fr)); gap: 10px; margin: 0; padding: 2px 12px 12px 30px; }
.mix-detail dt { font-size: 11.5px; color: var(--rp-text-muted); }
.mix-detail dd { margin: 2px 0 0; font-size: 13px; font-weight: 700; color: var(--rp-text-primary); font-variant-numeric: tabular-nums; overflow-wrap: anywhere; }

.empty {
  margin: 0; padding: 28px 12px;
  display: flex; flex-direction: column; align-items: center; gap: 10px;
  text-align: center; font-size: 13px; color: var(--rp-text-muted);
}
.empty i { font-size: 22px; color: var(--rp-text-faint); }

/* Inventory */
.inv-list { list-style: none; margin: 0; padding: 0; display: flex; flex-direction: column; gap: 2px; }
.inv-row { border-radius: 10px; }
.inv-link {
  display: flex; align-items: center; gap: 12px;
  padding: 7px 8px; border-radius: 10px;
  border: 1px solid transparent;
  color: inherit; text-decoration: none;
  transition: background-color .15s ease, border-color .15s ease;
}
a.inv-link { cursor: pointer; }
a.inv-link:hover { background: var(--rp-surface-raised); border-color: var(--rp-border); }
.inv-icon {
  width: 34px; height: 34px; border-radius: 10px; flex-shrink: 0;
  display: flex; align-items: center; justify-content: center; font-size: 13px;
  background: var(--rp-violet-icon); color: var(--rp-violet);
}
.inv-text { flex: 1; min-width: 0; display: flex; flex-direction: column; gap: 1px; }
.inv-label { font-size: 12.5px; font-weight: 600; color: var(--rp-text-primary); }
.inv-hint { font-size: 11px; font-weight: 500; color: var(--rp-text-muted); }
.inv-value { font-size: 15px; font-weight: 800; color: var(--rp-text-primary); letter-spacing: -.02em; font-variant-numeric: tabular-nums; }
.inv-go { font-size: 9px; color: var(--rp-text-faint); transition: transform .2s var(--rp-ease), color .15s ease; }
a.inv-link:hover .inv-go { transform: translateX(3px); color: var(--rp-accent); }

.inv-row--warn .inv-icon  { background: var(--rp-amber-icon); color: #ca8a04; }
.inv-row--warn .inv-value { color: #ca8a04; }
.inv-row--warn .inv-hint  { color: var(--rp-amber); }
.inv-row--alert .inv-icon  { background: var(--rp-red-icon); color: var(--rp-red); }
.inv-row--alert .inv-value,
.inv-row--alert .inv-hint  { color: var(--rp-red); }

.coverage { margin-top: 10px; padding-top: 10px; border-top: 1px solid var(--rp-border); }
.coverage-head { display: flex; justify-content: space-between; gap: 8px; font-size: 12px; color: var(--rp-text-muted); margin-bottom: 6px; }
.coverage-head strong { color: var(--rp-text-primary); font-weight: 700; }
.coverage-track { height: 6px; border-radius: 6px; background: var(--rp-surface-sunken); overflow: hidden; }
.coverage-fill { height: 100%; border-radius: 6px; background: var(--rp-green); transition: width 1.1s var(--rp-ease); }

/* ── PEOPLE AND SERVICES (customers · services · workers) ── */
.pp-list { list-style: none; margin: 0; padding: 0; display: flex; flex-direction: column; gap: 4px; }
.pp-row { padding: 8px 10px; border: 1px solid transparent; border-radius: 10px; cursor: default; transition: background-color .15s ease, border-color .15s ease; }
.pp-row:focus-visible { background: var(--rp-surface-raised); border-color: var(--rp-accent-border); }
.pp-top { display: flex; align-items: baseline; justify-content: space-between; gap: 10px; font-size: 13px; color: var(--rp-text-primary); }
.pp-top strong { font-weight: 600; min-width: 0; overflow-wrap: anywhere; }
.pp-top span { font-weight: 700; font-variant-numeric: tabular-nums; white-space: nowrap; }
.pp-bar { display: flex; height: 8px; margin-top: 6px; border-radius: 8px; background: var(--rp-surface-sunken); overflow: hidden; }
.pp-fill { display: block; height: 100%; transition: width 1s var(--rp-ease); }
.pp-fill--sales { background: var(--rp-accent); border-radius: 8px; }
.pp-fill--kept  { background: var(--rp-green); }
.pp-fill--paid  { background: #ea580c; }
.pp-sub, .pp-note { margin: 4px 0 0; font-size: 11.5px; color: var(--rp-text-muted); }
.pp-note { margin-top: 12px; padding-top: 10px; border-top: 1px solid var(--rp-border); }
.pp-legend { display: flex; align-items: center; gap: 6px; flex-wrap: wrap; margin: 12px 0 0; font-size: 11.5px; color: var(--rp-text-muted); }
.pp-legend .sl { display: inline-block; margin-left: 8px; }
.pp-legend .sl:first-child { margin-left: 0; }
.pp-dot-paid { background: #ea580c; }

/* ── shared tooltip (identical to the Home page tooltip) ── */
.tip {
  /* light mode tokens */
  --tip-bg: rgba(255, 255, 255, .98);
  --tip-text: #1c1410;
  --tip-label: #78716c;
  --tip-note: #57534e;
  --tip-border: var(--c-border-strong, #e7e5e4);
  --tip-divider: rgba(28, 20, 16, .09);
  --tip-dot-ring: rgba(28, 20, 16, .12);
  --tip-good: #059669;
  --tip-warn: #b45309;
  --tip-bad: #e11d48;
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
/* dark mode tokens */
html[data-theme="dark"] .tip {
  --tip-bg: rgba(28, 20, 16, .96);
  --tip-text: #faf5f0;
  --tip-label: #a8a29e;
  --tip-note: #d6d3d1;
  --tip-border: rgba(255, 255, 255, .08);
  --tip-divider: rgba(255, 255, 255, .12);
  --tip-dot-ring: rgba(255, 255, 255, .14);
  --tip-good: #34d399;
  --tip-warn: #fbbf24;
  --tip-bad: #fb7185;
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

/* ── Hover effects: only on devices that really hover (no sticky hover after a tap) ── */
@media (hover: hover) and (pointer: fine) {
  .card:hover, .stat:hover { box-shadow: var(--rp-shadow-lg); }
  .heat-cell:hover:not(:disabled) { transform: scale(1.08); border-color: rgb(var(--lv)); box-shadow: 0 6px 14px -6px rgba(var(--lv), .6); z-index: 1; }
  .margin-track:hover, .coverage-track:hover { box-shadow: 0 0 0 3px var(--rp-accent-soft); }
  .split-seg:hover { filter: brightness(1.12); }
  .pp-row:hover { background: var(--rp-surface-raised); border-color: var(--rp-border); }
}

/* ══════════════════════════════════════════════════════════
   RESPONSIVE
   --bleed-x / --bleed-y reclaim the shell's padding at every size,
   --rp-pad-x is the page's own inner side padding.
══════════════════════════════════════════════════════════ */

/* ── Large screens: more breathing room at the sides ── */
@media (min-width: 1500px) {
  .reports { --rp-pad-x: 32px; padding-bottom: 48px; }
}

/* ── Tablet landscape ── */
@media (max-width: 1100px) {
  .reports { --bleed-x: 22px; --bleed-y: 20px; }
  .summary-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
  .stat--hero { grid-column: 1 / -1; grid-row: auto; }
  .content-grid { grid-template-columns: minmax(0, 1fr); }
  /* Inventory is a short list: lay it out in two columns when it sits under the mix card */
  .inv-list { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); column-gap: 20px; }
  .heat-layout { gap: 18px; }
}

/* ── Tablet portrait ── */
@media (max-width: 900px) {
  .reports { --rp-pad-x: 16px; padding-top: 12px; padding-bottom: 32px; }
  .period-bar { gap: 10px; }
  .period-end { margin-left: 0; width: 100%; justify-content: space-between; }
  .picker-trigger { min-width: 180px; }
}
@media (max-width: 860px) {
  .heat-layout { grid-template-columns: minmax(0, 1fr); gap: 18px; }
  /* Stacked, the calendar would otherwise get huge cells */
  .heat--month .heat-cell { aspect-ratio: auto; min-height: 44px; }
  .heat--month.heat--dense .heat-cell { min-height: 36px; }
  .heat--day .heat-cell { min-height: 82px; }
  .heat--year .heat-cell { min-height: 62px; }
  .heat--hour .heat-cell { min-height: 54px; }
}

/* ── Phone ──
   Goals: edge-to-edge layout that uses the shell's top and side padding, a slim
   sticky bar (period only), big touch targets, export actions in the
   page header, and single-column cards. */
@media (max-width: 700px) {
  .reports {
    --bleed-x: 16px; --bleed-y: 16px; --rp-pad-x: 12px; --rp-gap: 10px;
    padding-top: 10px;
    padding-bottom: calc(32px + env(safe-area-inset-bottom, 0px));
  }

  /* Header: title on top, export row full width underneath */
  .page-header { flex-direction: column; align-items: stretch; gap: 12px; }
  .page-updated { display: block; }
  .report-toolbar--header { display: flex; width: 100%; }
  .report-toolbar--header .rt-btn { flex: 1; height: 44px; padding: 0 8px; font-size: 13px; }

  /* Sticky bar: group-by + navigation only */
  .period-bar {
    flex-direction: column; align-items: stretch; gap: 8px; padding: 8px 10px;
    border-radius: 14px; box-shadow: 0 0 0 6px var(--rp-bg), var(--rp-shadow);
  }
  .seg { width: 100%; }
  .seg-btn { flex: 1; text-align: center; padding: 9px 6px; font-size: 13px; }
  .period-nav { width: 100%; gap: 8px; }
  .icon-btn { width: 44px; height: 44px; border-radius: 11px; font-size: 13px; }
  .picker { flex: 1; min-width: 0; }
  .picker-trigger { width: 100%; min-width: 0; height: 44px; font-size: 14px; }
  .period-end { display: none; }

  /* Calendar picker becomes a compact bottom sheet with a dimmed backdrop */
  .picker-backdrop {
    display: block; position: fixed; inset: 0; z-index: 50;
    background: rgba(8, 10, 16, .5);
  }
  .picker-pop {
    position: fixed; left: 0; right: 0; bottom: 0; top: auto; z-index: 60;
    width: auto; max-width: none; max-height: 82vh; overflow-y: auto;
    padding: 8px 14px calc(12px + env(safe-area-inset-bottom, 0px));
    border-radius: 20px 20px 0 0; border-bottom: none;
    box-shadow: 0 -18px 50px -12px rgba(0,0,0,.45);
    transform-origin: bottom center;
  }
  .pop-enter-from, .pop-leave-to { opacity: 0; transform: translateY(32px); }
  .pk-grab { display: block; width: 36px; height: 4px; margin: 0 auto 8px; border-radius: 4px; background: var(--rp-border-strong); }
  .pk-span { margin-bottom: 8px; }
  .pk-span .seg-btn { padding: 8px 6px; font-size: 13px; }
  .pk-nav { width: 34px; height: 34px; font-size: 11.5px; }
  .pk-title { height: 34px; font-size: 14.5px; }
  .pk-days { gap: 3px; }
  .pk-day { height: 38px; font-size: 13.5px; }
  .pk-cell { height: 44px; font-size: 14px; }
  .pk-link { padding: 8px 10px; font-size: 13px; }
  .pk-range-box strong { font-size: 13px; }

  /* Summary: hero on top, KPI cards 2 × 2 with the icon above the text */
  .stat--hero { padding: 14px 14px; gap: 14px; }
  .hero-cols { gap: 14px; }
  .hero-col--profit { padding-left: 14px; }
  .stat:not(.stat--hero) { flex-direction: column; align-items: flex-start; gap: 10px; padding: 12px; }
  .stat:not(.stat--hero) .stat-body { width: 100%; flex: none; }

  /* Names (best seller / peak) may wrap to two lines instead of being cut off */
  .stat-body .stat-value--text {
    white-space: normal;
    display: -webkit-box;
    -webkit-line-clamp: 2;
    line-clamp: 2;
    -webkit-box-orient: vertical;
    overflow-wrap: anywhere;
    line-height: 1.25;
    font-size: 15px;
  }
  .stat-sub {
    white-space: normal;
    display: -webkit-box;
    -webkit-line-clamp: 2;
    line-clamp: 2;
    -webkit-box-orient: vertical;
    overflow: hidden;
    line-height: 1.35;
  }

  /* Thicker progress tracks are easier to tap */
  .margin-track { height: 12px; border-radius: 12px; }
  .margin-fill { border-radius: 12px; }
  .coverage-track { height: 10px; border-radius: 10px; }
  .coverage-fill { border-radius: 10px; }
  .split-bar { height: 12px; }

  /* Cards */
  .card { padding: 12px; border-radius: 12px; }
  .card-head { gap: 12px; margin-bottom: 12px; }
  .card-head-l { flex-basis: 100%; }
  .card-head .seg, .card-head .legend-row { width: 100%; }
  .card-head .seg .seg-btn { padding: 9px 6px; }
  .legend-chip { flex: 1; justify-content: center; padding: 9px 12px; font-size: 12.5px; }

  /* Chart */
  .chart-area { height: 240px; }

  /* Heatmap */
  .heat { gap: 5px; }
  .heat-cell { border-radius: 9px; }
  .heat--day .heat-cell { min-height: 76px; }
  .hc-num { font-size: 16px; }
  .hc-amt { font-size: 10px; }
  .heat--year { grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 8px; }
  .heat--year.heat--dense { grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 5px; }
  .heat--hour { grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 6px; }
  .heat--hour .heat-cell { min-height: 50px; }
  .hc-hour { font-size: 12px; }
  .heat-day { padding: 14px 12px; }
  .heat-day-value { font-size: 21px; }
  .heat-day-head .link-btn { padding: 8px 10px; }

  /* Mix + inventory */
  .mix-row { padding: 10px 8px; }
  .mix-detail { padding-left: 10px; padding-right: 10px; }
  .mix-list--all { max-height: 380px; }
  .donut { position: relative; top: auto; margin: 0 auto; }
  .inv-list { display: flex; }
  .inv-link { padding: 10px 8px; }

  /* People and services */
  .pp-bar { height: 10px; }

  /* Tooltip a touch narrower so it never crowds the screen edge */
  .tip { min-width: 140px; max-width: calc(100vw - 20px); }
}

/* ── Small phone (≤ 480px) ── */
@media (max-width: 480px) {
  /* Sales and profit stack so each number gets the full card width */
  .hero-cols { grid-template-columns: minmax(0, 1fr); gap: 14px; }
  .hero-col--profit { padding-left: 0; border-left: none; padding-top: 14px; border-top: 1px solid var(--rp-accent-border); }
  .hero-col .stat-value--xl { font-size: clamp(24px, 11cqw, 34px); }

  /* Week strip → easy-to-tap list: day on the left, amount on the right */
  .heat--day { grid-template-columns: minmax(0, 1fr); gap: 6px; }
  .heat--day .heat-cell {
    flex-direction: row; justify-content: flex-start; gap: 12px;
    min-height: 52px; padding: 8px 14px;
  }
  .heat--day .hc-dow { width: 36px; text-align: left; font-size: 12px; }
  .heat--day .hc-num { font-size: 18px; min-width: 26px; }
  .heat--day .hc-amt { margin-left: auto; font-size: 13px; }
  .heat--year .heat-cell { min-height: 58px; }
  .mix-amt { font-size: 11.5px; }
}

/* ── Very narrow phones (≤ 380px) ── */
@media (max-width: 380px) {
  .reports { --rp-pad-x: 10px; }
  .mix-amt { display: none; }
  .stat:not(.stat--hero) { padding: 12px; }
  .seg-btn { font-size: 12.5px; }
  .picker-trigger { font-size: 13px; }
  .heat-day-value { font-size: 19px; }
}

/* ── Landscape phones: keep the sticky bar short so content still fits ── */
@media (max-height: 480px) and (orientation: landscape) and (max-width: 1000px) {
  .period-bar { flex-direction: row; flex-wrap: nowrap; align-items: center; }
  .seg { width: auto; flex-shrink: 0; }
  .period-nav { flex: 1; min-width: 0; width: auto; }
  .picker-pop { max-height: 92vh; }
  .chart-area { height: 200px; }
}

@media (prefers-reduced-motion: reduce) {
  .reports * { transition: none !important; }
}
</style>

<!-- ══════════════════════════════════════════════════════
     GLOBAL (unscoped) — print rules only.
     Prints ONLY .print-sheet: a purpose-built, always-light,
     colour-coded report (not a restyled copy of the screen UI).
══════════════════════════════════════════════════════ -->
<style>
@media print {
  @page {
    size: auto;
    margin: 17mm 14mm 18mm;
    @top-left     { content: "Sheem Steel · POS & Inventory"; font: 600 8px 'Inter', Arial, sans-serif; color: #94a3b8; }
    @top-right    { content: "Sales & Inventory Report"; font: 600 8px 'Inter', Arial, sans-serif; color: #94a3b8; }
    @bottom-left  { content: "Confidential · For internal use"; font: 600 8px 'Inter', Arial, sans-serif; color: #94a3b8; }
    @bottom-right { content: "Page " counter(page) " of " counter(pages); font: 700 8.5px 'Inter', Arial, sans-serif; color: #475569; }
  }
  /* The letterhead already carries the branding on page 1 */
  @page :first {
    @top-left  { content: none; }
    @top-right { content: none; }
  }

  /* The app shell often fixes html/body height with overflow hidden so the
     sidebar layout can scroll internally; print would then only capture the
     visible viewport. Force natural height/overflow so the whole report prints. */
  html, body { height: auto !important; overflow: visible !important; background: #fff !important; }
  body * { overflow: visible !important; }

  body * { visibility: hidden !important; }
  #reports-print-area,
  #reports-print-area * { visibility: visible !important; }

  /* Pull the report out of the app shell's flow so hidden sidebar/nav boxes
     can't squeeze it into a corner of the page. */
  #reports-print-area {
    position: absolute !important;
    top: 0 !important; left: 0 !important;
    width: 100% !important; max-width: 100% !important;
    padding: 0 !important; margin: 0 !important;
    background: #fff !important;
    display: block !important;
    font-family: 'Inter', Arial, Helvetica, sans-serif !important;
    color: #0f172a !important;
  }

  /* Hide every interactive piece (including the sticky period bar and the tooltip); show only the print sheet */
  #reports-print-area > :not(.print-sheet) { display: none !important; }
  #reports-print-area .print-sheet { display: block !important; }

  .print-sheet,
  .print-sheet * {
    -webkit-print-color-adjust: exact !important;
    print-color-adjust: exact !important;
    box-sizing: border-box;
  }
  .print-sheet { font-size: 10.5px; line-height: 1.5; color: #0f172a; }
  .print-sheet p, .print-sheet h1, .print-sheet h2, .print-sheet dl, .print-sheet dd, .print-sheet ul { margin: 0; }
  .print-sheet b { font-weight: 700; }

  /* ── Letterhead ── */
  .ps-band { height: 6px; border-radius: 3px; background: linear-gradient(90deg, #0f172a 0%, #0f172a 55%, #EA580C 55%, #F59E0B 100%); }
  .ps-head-row { display: flex; justify-content: space-between; align-items: center; gap: 24px; padding: 14px 0 14px; }
  .ps-brand { display: flex; align-items: center; gap: 12px; }
  .ps-logo {
    display: inline-flex; align-items: center; justify-content: center;
    width: 40px; height: 40px; border-radius: 9px;
    font-size: 15px; font-weight: 800; letter-spacing: .02em;
    color: #fff; background: #EA580C;
  }
  .ps-brand-name { font-size: 19px; font-weight: 800; letter-spacing: -.02em; color: #0f172a; line-height: 1.1; }
  .ps-brand-tag  { margin-top: 3px !important; font-size: 9.5px; font-weight: 600; letter-spacing: .08em; text-transform: uppercase; color: #64748b; }

  .ps-meta { display: grid; grid-template-columns: auto auto; column-gap: 20px; row-gap: 3px; padding: 8px 14px; border: 1px solid #e2e8f0; border-radius: 8px; background: #f8fafc; }
  .ps-meta > div { display: contents; }
  .ps-meta dt { font-size: 8px; font-weight: 700; letter-spacing: .08em; text-transform: uppercase; color: #94a3b8; align-self: center; }
  .ps-meta dd { font-size: 10px; font-weight: 600; color: #0f172a; text-align: right; white-space: nowrap; }

  .ps-title-row {
    display: flex; align-items: center; justify-content: space-between; gap: 16px;
    padding: 14px 18px; border-radius: 8px; border-left: 5px solid #EA580C;
    background: #0f172a; color: #fff;
  }
  .ps-kicker { font-size: 8.5px; font-weight: 700; letter-spacing: .14em; text-transform: uppercase; color: #fdba74; }
  .ps-title  { margin-top: 3px !important; font-size: 21px; font-weight: 800; letter-spacing: -.02em; color: #fff; line-height: 1.15; }
  .ps-title-right { text-align: right; }
  .ps-period { font-size: 14px; font-weight: 700; color: #fff; }
  .ps-chip {
    display: inline-block; margin-top: 5px; padding: 2px 9px; border-radius: 10px;
    font-size: 8.5px; font-weight: 800; letter-spacing: .06em; text-transform: uppercase;
  }
  .ps-chip--live   { color: #064e3b; background: #6ee7b7; }
  .ps-chip--closed { color: #334155; background: #e2e8f0; }

  /* ── Sections ── */
  .ps-section { margin-top: 22px; }
  .ps-section--keep { break-inside: avoid; page-break-inside: avoid; }
  .ps-h2 {
    display: flex; align-items: center; gap: 9px;
    padding-bottom: 7px; margin-bottom: 11px;
    font-size: 13px; font-weight: 800; letter-spacing: -.01em; color: #0f172a;
    border-bottom: 1.5px solid #0f172a;
    break-after: avoid; page-break-after: avoid;
  }
  .ps-h2 small { margin-left: auto; font-size: 9px; font-weight: 600; color: #94a3b8; }
  .ps-num {
    display: inline-flex; align-items: center; justify-content: center;
    min-width: 22px; height: 20px; padding: 0 5px; border-radius: 5px;
    font-size: 9px; font-weight: 800; letter-spacing: .04em; color: #fff; background: #EA580C;
  }
  .ps-empty { padding: 14px; text-align: center; color: #94a3b8; border: 1px dashed #cbd5e1; border-radius: 6px; }
  .ps-lead { margin-bottom: 12px !important; padding: 10px 14px; border-left: 3px solid #EA580C; border-radius: 0 6px 6px 0; background: #f8fafc; font-size: 10.5px; line-height: 1.6; color: #334155; }

  /* ── KPI tiles ── */
  .ps-hero { display: grid; grid-template-columns: repeat(3, 1fr); gap: 9px; }
  .ps-kpis { display: grid; grid-template-columns: repeat(5, 1fr); gap: 8px; margin-top: 9px; }
  .ps-hero-kpi, .ps-kpi {
    --t: #EA580C; --ts: #FFF1E8;
    break-inside: avoid; page-break-inside: avoid;
  }
  .ps-hero-kpi { padding: 12px 14px 13px; border-radius: 8px; background: var(--ts); border-top: 3px solid var(--t); }
  .ps-kpi { padding: 8px 10px 9px; border-radius: 6px; background: #fff; border: 1px solid #e2e8f0; border-left: 3px solid var(--t); }
  .ps-kpi--orange { --t: #EA580C; --ts: #FFF1E8; }
  .ps-kpi--green  { --t: #059669; --ts: #E7F8F0; }
  .ps-kpi--teal   { --t: #0D9488; --ts: #E4F6F4; }
  .ps-kpi--amber  { --t: #D97706; --ts: #FEF3E2; }
  .ps-kpi--violet { --t: #6D5BD0; --ts: #EFEDFC; }
  .ps-kpi--blue   { --t: #2563EB; --ts: #E8F0FE; }
  .ps-kpi--rose   { --t: #DB2777; --ts: #FDEBF3; }
  .ps-kpi--cyan   { --t: #0891B2; --ts: #E3F5F9; }
  .ps-kpi-label { font-size: 8px; font-weight: 800; letter-spacing: .07em; text-transform: uppercase; color: var(--t); }
  .ps-hero-value { margin-top: 4px !important; font-size: 22px; font-weight: 800; letter-spacing: -.03em; color: #0f172a; white-space: nowrap; line-height: 1.15; }
  .ps-kpi-value { margin-top: 3px !important; font-size: 13.5px; font-weight: 800; letter-spacing: -.02em; color: #0f172a; white-space: nowrap; }
  .ps-kpi-value--text { font-size: 11px; white-space: normal; overflow-wrap: anywhere; line-height: 1.25; letter-spacing: -.01em; }
  .ps-kpi-sub { margin-top: 2px !important; font-size: 8.5px; color: #64748b; line-height: 1.35; }

  /* ── Callouts ── */
  .ps-callout { margin-top: 10px !important; padding: 8px 12px; border-radius: 6px; font-size: 10px; border-left: 4px solid; break-inside: avoid; }
  .ps-callout b { margin-right: 6px; font-size: 8.5px; letter-spacing: .07em; text-transform: uppercase; }
  .ps-callout--up    { color: #065f46; background: #E7F8F0; border-color: #059669; }
  .ps-callout--down  { color: #9f1239; background: #FFE4E6; border-color: #e11d48; }
  .ps-callout--flat  { color: #475569; background: #f1f5f9; border-color: #94a3b8; }
  .ps-callout--alert { margin: 0 0 10px !important; color: #9a3412; background: #FFF4E5; border-color: #EA580C; }

  /* ── Chart ── */
  .ps-legend { display: flex; gap: 14px; margin-bottom: 6px; font-size: 9.5px; font-weight: 600; color: #475569; }
  .ps-legend span { display: inline-flex; align-items: center; gap: 5px; }
  .ps-dot { display: inline-block; width: 8px; height: 8px; border-radius: 50%; }
  .ps-dot--orange { background: #EA580C; }
  .ps-dot--green  { background: #10b981; }
  .ps-chart { display: block; width: 100%; height: auto; border: 1px solid #e2e8f0; border-radius: 6px; padding: 8px; }

  /* ── Tables ── */
  .ps-table { width: 100%; border-collapse: collapse; font-size: 10px; }
  .ps-table thead { display: table-header-group; }
  .ps-table tfoot { display: table-footer-group; }
  .ps-table tr { break-inside: avoid; page-break-inside: avoid; }
  .ps-table th {
    padding: 7px 8px; text-align: left;
    font-size: 8px; font-weight: 800; letter-spacing: .07em; text-transform: uppercase;
    color: #fff; background: #0f172a;
  }
  .ps-table th:first-child { border-top-left-radius: 5px; }
  .ps-table th:last-child  { border-top-right-radius: 5px; }
  .ps-table th.num { text-align: right; }
  .ps-table td { padding: 6px 8px; border-bottom: 1px solid #e2e8f0; vertical-align: middle; }
  .ps-table tbody tr:nth-child(even) td { background: #f8fafc; }
  .ps-table .num { text-align: right; white-space: nowrap; font-variant-numeric: tabular-nums; }
  .ps-table .c-rank { width: 30px; text-align: center; }
  .ps-table .c-share { width: 120px; }
  .ps-table .ps-row--rest td { color: #64748b; font-style: italic; background: #fff !important; border-bottom: 1px dashed #cbd5e1; }
  .ps-table tfoot td {
    padding: 8px 8px; font-weight: 800; color: #0f172a;
    background: #f1f5f9; border-top: 2px solid #0f172a; border-bottom: none;
  }
  .ps-strong { font-weight: 700; color: #0f172a; }
  .ps-pos { color: #047857; font-weight: 700; }
  .ps-neg { color: #be123c; font-weight: 700; }

  .ps-rank {
    display: inline-flex; align-items: center; justify-content: center;
    width: 18px; height: 18px; border-radius: 50%;
    font-size: 9px; font-weight: 800; color: #334155; background: #e2e8f0;
  }
  .ps-rank--lead { color: #fff; background: #EA580C; }
  .ps-share { display: flex; align-items: center; gap: 6px; }
  .ps-share-bar { flex: 1; height: 5px; border-radius: 5px; background: #e2e8f0; display: block; }
  .ps-share-bar i { display: block; height: 100%; border-radius: 5px; background: #0f172a; }
  .ps-share-bar i.ps-share-bar--lead { background: #EA580C; }
  .ps-share b { width: 34px; text-align: right; font-size: 9.5px; color: #475569; font-variant-numeric: tabular-nums; }

  /* ── Inventory ── */
  .ps-inv { display: grid; grid-template-columns: repeat(5, 1fr); gap: 8px; }
  .ps-inv-box { padding: 9px 11px; border-radius: 6px; background: #fff; border: 1px solid #e2e8f0; border-top: 3px solid #6D5BD0; }
  .ps-inv-box p { font-size: 8px; font-weight: 800; letter-spacing: .06em; text-transform: uppercase; color: #6D5BD0; }
  .ps-inv-box strong { display: block; margin-top: 3px; font-size: 17px; font-weight: 800; letter-spacing: -.02em; color: #0f172a; }
  .ps-inv-box--warn  { background: #FEF3E2; border-color: #FCD9A8; border-top-color: #D97706; }
  .ps-inv-box--warn p, .ps-inv-box--warn strong { color: #B45309; }
  .ps-inv-box--alert { background: #FFE4E6; border-color: #FBB6C0; border-top-color: #e11d48; }
  .ps-inv-box--alert p, .ps-inv-box--alert strong { color: #be123c; }
  .ps-cover { margin-top: 11px; }
  .ps-cover-head { display: flex; justify-content: space-between; margin-bottom: 4px; font-size: 9.5px; color: #64748b; }
  .ps-cover-head strong { color: #0f172a; }
  .ps-cover-track { height: 6px; border-radius: 6px; background: #e2e8f0; }
  .ps-cover-track i { display: block; height: 100%; border-radius: 6px; background: #10b981; }

  /* ── Notes & sign-off ── */
  .ps-notes { padding: 0 0 0 16px; font-size: 9.5px; line-height: 1.6; color: #475569; list-style: disc; }
  .ps-notes li { margin-bottom: 2px; }
  .ps-notes b { color: #0f172a; }
  .ps-sign { display: grid; grid-template-columns: 1.3fr 1.3fr 0.8fr; gap: 28px; margin-top: 30px; }
  .ps-sign span { display: block; height: 22px; border-bottom: 1px solid #0f172a; }
  .ps-sign p { margin-top: 4px !important; font-size: 8.5px; font-weight: 700; letter-spacing: .08em; text-transform: uppercase; color: #64748b; }

  /* ── End of report ── */
  .ps-end {
    display: flex; justify-content: space-between; gap: 12px;
    margin-top: 24px; padding-top: 8px;
    font-size: 8.5px; color: #94a3b8; border-top: 2px solid #0f172a;
  }
}
</style>