<template>
  <Layout>
    <div class="sales-page" ref="pageRef" :class="{ 'sales-page--has-bar': selectedSales.length > 0, 'sales-page--picker': pickerOpen }">

      <!-- ── PAGE HEADER (one compact row: SALES / Transaction  ·····  New Sale) ──
           Same markup and sizes as the Product List header. -->
      <header class="page-header">
        <div class="page-heading">
          <div class="page-title-row">
            <span class="page-eyebrow">Sales</span>
            <span class="page-crumb-sep" aria-hidden="true">/</span>
            <h1 class="page-title">Transaction</h1>
          </div>
        </div>
        <div class="header-actions">
          <button v-if="selectedSales.length > 0" @click="openPasswordModal" class="btn btn--danger btn--sm">
            <i class="fa-solid fa-trash"></i> Delete selected
            <span class="selected-count">{{ selectedSales.length }}</span>
          </button>
          <RouterLink to="/point-of-sale" class="btn btn--primary btn--sm">
            <i class="fa-solid fa-plus"></i> New Sale
          </RouterLink>
        </div>
      </header>

      <!-- ═════════ STICKY BLOCK: summary cards + search + period ═════════
           Desktop: the whole block stays pinned to the very top.
           Tablet / phone: the block dissolves (display: contents) and only the
           slim search + period toolbar stays pinned; the cards scroll away. -->
      <div class="sticky-controls" :class="{ 'is-stuck': isStuck }" ref="stickyRef">

        <!-- Summary cards (same compact style as the Product List cards) -->
        <section class="kpi-strip" aria-label="Sales summary">
          <div class="kpi-card kpi-card--featured">
            <span class="kpi-icon kpi-icon--accent"><i class="fa-solid fa-receipt"></i></span>
            <span class="kpi-body">
              <span class="kpi-label">Receipts</span>
              <span class="kpi-value">{{ showStats ? filteredSales.length.toLocaleString('en-US') : '—' }}</span>
              <span class="kpi-hint">{{ showStats ? statusHint : 'Loading…' }}</span>
            </span>
          </div>

          <div class="kpi-card">
            <span class="kpi-icon kpi-icon--green"><i class="fa-solid fa-peso-sign"></i></span>
            <span class="kpi-body">
              <span class="kpi-label">Total sales</span>
              <span class="kpi-value">{{ showStats ? '₱' + formatAmount(stats.total) : '—' }}</span>
              <span class="kpi-hint">Paid receipts only</span>
            </span>
          </div>

          <div class="kpi-card">
            <span class="kpi-icon kpi-icon--blue"><i class="fa-solid fa-chart-simple"></i></span>
            <span class="kpi-body">
              <span class="kpi-label">Average sale</span>
              <span class="kpi-value">{{ showStats ? '₱' + formatAmount(stats.average) : '—' }}</span>
              <span class="kpi-hint">Per paid receipt</span>
            </span>
          </div>

          <div class="kpi-card kpi-card--scope" :class="{ 'kpi-card--search': isSearching }">
            <span class="kpi-icon" :class="isSearching ? 'kpi-icon--amber' : 'kpi-icon--violet'">
              <i class="fa-solid" :class="isSearching ? 'fa-magnifying-glass' : 'fa-calendar-days'"></i>
            </span>
            <span class="kpi-body">
              <span class="kpi-label">Showing</span>
              <span class="kpi-value kpi-value--text">{{ isSearching ? 'All dates' : selectedPeriodLabel }}</span>
              <span class="kpi-hint">{{ isSearching ? 'Search ignores the date' : 'Pick a day, month, year or range' }}</span>
            </span>
          </div>
        </section>

        <!-- Toolbar: search + period (same Day / Month / Year, ‹ calendar ›, One / Range picker as Reports) -->
        <section class="toolbar" aria-label="Search and period" ref="toolbarRef">
          <div class="search-field">
            <i class="fa-solid fa-magnifying-glass search-icon" aria-hidden="true"></i>
            <input
              ref="searchInput"
              v-model="search"
              type="search"
              class="search-input"
              placeholder="Search receipt no., customer, clerk, amount…"
              aria-label="Search sales receipts"
              autocomplete="off"
              @keydown.esc="search = ''"
            />
            <button v-if="search" class="search-clear" @click="clearSearch" aria-label="Clear search">
              <i class="fa-solid fa-xmark"></i>
            </button>
            <kbd v-else class="search-kbd" aria-hidden="true">/</kbd>
          </div>

          <div class="period-group" :class="{ 'period-group--muted': isSearching }" role="group" aria-label="Receipt period">
            <!-- 1. Pick the unit: Day / Month / Year -->
            <div class="seg" role="group" aria-label="Group receipts by">
              <button
                v-for="m in MODES"
                :key="m.key"
                type="button"
                class="seg-btn"
                :class="{ 'seg-btn--active': unitNow === m.key }"
                :aria-pressed="unitNow === m.key"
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

              <!-- Custom calendar picker (same as Reports) -->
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

                    <!-- One / Range switch -->
                    <div class="seg seg--sm pk-span" role="group" :aria-label="`Show one ${labelUnit} or a range`">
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

                    <!-- Days (Day mode picks a day, Range of days picks start → end) -->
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
                          :disabled="c.future"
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
                        :disabled="c.future"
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
                        :aria-pressed="c.selected"
                        @mouseenter="pkHoverYear(c.y)"
                        @focus="pkHoverYear(c.y)"
                        @click="pkPickYear(c.y)"
                      >{{ c.y }}</button>
                    </div>

                    <div class="pk-foot">
                      <button type="button" class="pk-link pk-link--muted" @click="closePicker(true)">Close</button>
                      <span class="pk-foot-end">
                        <button type="button" class="pk-link" @click="pkAllTime">
                          <i class="fa-solid fa-infinity"></i>All time
                        </button>
                        <button v-if="mode !== 'range'" type="button" class="pk-link" :disabled="isCurrentPeriod" @click="pkGoCurrent">
                          <i class="fa-solid fa-location-crosshairs"></i>{{ currentLabel }}
                        </button>
                      </span>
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
          </div>
        </section>

        <!-- Search context -->
        <p v-if="isSearching" class="search-note" role="status">
          <i class="fa-solid fa-circle-info"></i>
          <span>
            <strong>{{ filteredSales.length }}</strong> match{{ filteredSales.length === 1 ? '' : 'es' }}
            for “{{ search.trim() }}” across all dates.
          </span>
          <button class="link-btn" @click="clearSearch">Clear search</button>
        </p>
      </div>

      <!-- ── TABLE CARD ── -->
      <div class="table-card" ref="tableRef">

        <!-- Phone-only tools: select all + sort (the table header is hidden on phones) -->
        <div v-if="!loading && !loadError && pagedSales.length" class="mobile-tools">
          <label class="mobile-selectall">
            <span class="checkbox-wrap" :class="{ 'checkbox-wrap--partial': somePageSelected }">
              <input
                type="checkbox"
                :checked="allPageSelected"
                aria-label="Select all receipts on this page"
                @change="toggleSelectAll"
              />
              <span class="checkbox-box">
                <i class="fa-solid" :class="somePageSelected ? 'fa-minus' : 'fa-check'"></i>
              </span>
            </span>
            <span>Select all</span>
          </label>

          <div class="mobile-sort">
            <span>Sort</span>
            <button
              ref="sortTrigger"
              type="button"
              class="sort-trigger"
              :class="{ 'sort-trigger--open': sortOpen }"
              aria-haspopup="listbox"
              :aria-expanded="sortOpen"
              @click="toggleSort"
            >
              <span class="sort-trigger-label">{{ sortLabel }}</span>
              <i class="fa-solid fa-chevron-down" aria-hidden="true"></i>
            </button>
          </div>
        </div>

        <!-- Loading -->
        <div v-if="loading" class="state-block" aria-busy="true">
          <div class="skel-row" v-for="n in 6" :key="n"></div>
        </div>

        <!-- Error -->
        <div v-else-if="loadError" class="state-block state-block--center" role="alert">
          <i class="fa-solid fa-triangle-exclamation state-icon state-icon--error"></i>
          <p class="state-title">{{ loadError }}</p>
          <button class="btn btn--ghost" @click="loadSales">Try again</button>
        </div>

        <!-- Table (turns into receipt cards on phones) -->
        <div v-else class="table-wrap">
          <table class="data-table">
            <thead>
              <tr>
                <th class="th-checkbox">
                  <label class="checkbox-wrap" :class="{ 'checkbox-wrap--partial': somePageSelected }">
                    <input
                      type="checkbox"
                      :checked="allPageSelected"
                      :disabled="!pagedSales.length"
                      aria-label="Select all receipts on this page"
                      @change="toggleSelectAll"
                    />
                    <span class="checkbox-box">
                      <i class="fa-solid" :class="somePageSelected ? 'fa-minus' : 'fa-check'"></i>
                    </span>
                  </label>
                </th>
                <th><button class="sort-btn" @click="setSort('date')">Date <i :class="sortIcon('date')"></i></button></th>
                <th>Receipt no.</th>
                <th><button class="sort-btn" @click="setSort('customer')">Customer <i :class="sortIcon('customer')"></i></button></th>
                <th class="th-right"><button class="sort-btn sort-btn--right" @click="setSort('amount')">Amount <i :class="sortIcon('amount')"></i></button></th>
                <th>Payment</th>
                <th>Status</th>
                <th>Clerk</th>
                <th class="th-go"><span class="sr-only">Open</span></th>
              </tr>
            </thead>
            <tbody>
              <tr
                v-for="sale in pagedSales"
                :key="sale.SaleID"
                :data-sale-row="sale.SaleID"
                class="row-click"
                :class="{ 'row--selected': selectedSales.includes(sale.SaleID), 'row-highlight': highlightedSaleId === sale.SaleID }"
                @click="onRowClick($event, sale)"
              >
                <td class="th-checkbox td-chk" data-label="Select">
                  <label class="checkbox-wrap">
                    <input
                      type="checkbox"
                      :checked="selectedSales.includes(sale.SaleID)"
                      :aria-label="`Select ${receiptNo(sale)}`"
                      @change="toggleOne(sale.SaleID)"
                    />
                    <span class="checkbox-box"><i class="fa-solid fa-check"></i></span>
                  </label>
                </td>
                <td class="cell-muted td-date" data-label="Date">{{ sale.formatted_date }}</td>
                <td class="td-rec" data-label="Receipt">
                  <RouterLink :to="`/sales/${sale.SaleID}`" class="receipt-link">
                    <template v-for="(s, i) in segments(receiptNo(sale))" :key="i"><mark v-if="s.m">{{ s.t }}</mark><template v-else>{{ s.t }}</template></template>
                  </RouterLink>
                </td>
                <td class="cell-secondary td-cust" data-label="Customer">
                  <template v-for="(s, i) in segments(sale.CustomerName)" :key="i"><mark v-if="s.m">{{ s.t }}</mark><template v-else>{{ s.t }}</template></template>
                </td>
                <td class="cell-amount td-amt" data-label="Amount">₱{{ formatAmount(sale.TotalAmount) }}</td>
                <td class="cell-muted td-pay" data-label="Payment">{{ sale.PaymentMethod }}</td>
                <td class="td-stat" data-label="Status">
                  <span class="status-pill" :class="sale.Status === 'Paid' ? 'status-pill--paid' : 'status-pill--void'">
                    {{ sale.Status }}
                  </span>
                </td>
                <td class="cell-muted td-clerk" data-label="Clerk">
                  <template v-for="(s, i) in segments(sale.ClerkName)" :key="i"><mark v-if="s.m">{{ s.t }}</mark><template v-else>{{ s.t }}</template></template>
                </td>
                <td class="th-go td-go"><i class="fa-solid fa-chevron-right row-go" aria-hidden="true"></i></td>
              </tr>

              <tr v-if="filteredSales.length === 0">
                <td colspan="9" class="td-empty">
                  <div class="empty-state">
                    <i :class="isSearching ? 'fa-solid fa-magnifying-glass' : 'fa-solid fa-receipt'"></i>
                    <template v-if="isSearching">
                      <p>No receipts match “{{ search.trim() }}”</p>
                      <span>Try a receipt number like SR-00085, a customer name, or an amount.</span>
                      <button class="btn btn--ghost btn--sm" @click="clearSearch">Clear search</button>
                    </template>
                    <template v-else>
                      <p>No sales found for {{ selectedPeriodLabel }}</p>
                      <span>Pick a different date or range, or search to find a receipt from any date.</span>
                      <button v-if="mode !== 'all'" class="btn btn--ghost btn--sm" @click="setAll()">Show all time</button>
                    </template>
                  </div>
                </td>
              </tr>
            </tbody>
          </table>
        </div>

        <!-- Footer: how many are showing + pagination (same as Product List) -->
        <div v-if="!loading && !loadError && filteredSales.length > 0" class="table-footer table-footer--pager">
          <div class="footer-text">
            Showing <strong>{{ rangeStartN }}–{{ rangeEndN }}</strong> of {{ filteredSales.length }} receipts
          </div>

          <div class="footer-controls">
            <label class="pager-size">
              Rows
              <select v-model.number="pageSize" aria-label="Rows per page">
                <option :value="25">25</option>
                <option :value="50">50</option>
                <option :value="100">100</option>
              </select>
            </label>

            <nav v-if="totalPages > 1" class="pager" aria-label="Receipt pages">
              <button type="button" class="pager-btn pager-btn--wide" :disabled="page === 1" @click="goToPage(page - 1)">
                <i class="fa-solid fa-chevron-left"></i> Previous
              </button>
              <template v-for="(it, i) in pageItems" :key="i">
                <span v-if="it === '…'" class="pager-gap" aria-hidden="true">…</span>
                <button
                  v-else
                  type="button"
                  class="pager-btn pager-btn--num"
                  :class="{ 'pager-btn--on': it === page }"
                  :aria-current="it === page ? 'page' : undefined"
                  :aria-label="`Page ${it}`"
                  @click="goToPage(it)"
                >{{ it }}</button>
              </template>
              <button type="button" class="pager-btn pager-btn--wide" :disabled="page === totalPages" @click="goToPage(page + 1)">
                Next <i class="fa-solid fa-chevron-right"></i>
              </button>
            </nav>
          </div>
        </div>
      </div>

      <!-- ── SORT DROPDOWN (phones): small custom menu anchored to the Sort button ── -->
      <Transition name="menu">
        <div v-if="sortOpen" class="menu-backdrop" @click="closeSort">
          <div
            ref="menuEl"
            class="sort-menu"
            :class="{ 'sort-menu--up': menuPos.up }"
            :style="menuPos.style"
            role="listbox"
            aria-label="Sort receipts"
            @click.stop
            @keydown="onMenuKey"
          >
            <p class="sort-menu-title">Sort by</p>
            <button
              v-for="(o, i) in sortOptions"
              :key="o.value"
              type="button"
              role="option"
              class="sort-opt"
              :class="{ 'sort-opt--on': sortChoice === o.value, 'sort-opt--sep': i > 0 && i % 2 === 0 }"
              :aria-selected="sortChoice === o.value"
              @click="chooseSort(o.value)"
            >
              <i :class="o.icon" class="sort-opt-icon" aria-hidden="true"></i>
              <span>{{ o.label }}</span>
              <i v-if="sortChoice === o.value" class="fa-solid fa-check sort-opt-check" aria-hidden="true"></i>
            </button>
          </div>
        </div>
      </Transition>

      <!-- BACK TO TOP (phones and tablets only) -->
      <button
        type="button"
        class="back-top"
        :class="{ 'back-top--on': showTop }"
        :inert="showTop ? null : ''"
        aria-label="Back to top"
        @click="scrollToTop"
      >
        <i class="fa-solid fa-arrow-up"></i>
      </button>

    </div>

    <!-- ── FLOATING SELECTION BAR ──
         Stays pinned to the bottom of the screen while receipts are selected,
         so Cancel / Delete are reachable no matter how far the list is
         scrolled. Hidden while a modal (or the date picker) is open. -->
    <Teleport to="body">
      <transition name="float-bar">
        <div
          v-if="selectedSales.length > 0 && !passwordModal && !successModal && !pickerOpen"
          class="float-bar"
          role="region"
          aria-label="Selected receipts actions"
        >
          <span class="float-bar-count" aria-live="polite">
            <span class="float-bar-badge">{{ selectedSales.length }}</span>
            selected
          </span>
          <div class="float-bar-actions">
            <button type="button" class="float-btn float-btn--cancel" @click="clearSelection">
              <i class="fa-solid fa-xmark" aria-hidden="true"></i> Cancel
            </button>
            <button type="button" class="float-btn float-btn--delete" @click="openPasswordModal">
              <i class="fa-solid fa-trash-can" aria-hidden="true"></i> Delete
            </button>
          </div>
        </div>
      </transition>
    </Teleport>

    <!-- ── ADMIN PASSWORD MODAL ──
         Admins confirm with their own password; everyone else (e.g. a
         Cashier) needs an administrator to type theirs. The server checks
         it against the active administrators — see SaleController. -->
    <transition name="modal-fade">
      <div v-if="passwordModal" class="modal-backdrop" @click.self="closePasswordModal">
        <div class="del-modal">
          <div class="del-modal-icon-ring">
            <div class="del-modal-icon"><i class="fa-solid fa-shield-halved"></i></div>
          </div>
          <div class="del-modal-body">
            <h3 class="del-modal-title">Admin Verification Required</h3>
            <p class="del-modal-desc">
              You're about to delete <strong>{{ selectedSales.length }}</strong> sale receipt{{ selectedSales.length !== 1 ? 's' : '' }}.
              Stock for the items sold will be returned to inventory.
              <template v-if="isAdmin">Enter your admin password to confirm.</template>
              <template v-else>Ask an administrator to enter their password to approve this.</template>
            </p>

            <div class="pw-field">
              <label class="pw-label">{{ isAdmin ? 'Admin Password' : 'Administrator Password' }}</label>
              <div class="input-wrap">
                <i class="fa-solid fa-lock input-icon"></i>
                <input
                  :type="showPw ? 'text' : 'password'"
                  v-model="adminPassword"
                  class="pw-input"
                  :placeholder="isAdmin ? 'Enter your password' : 'Enter administrator password'"
                  autocomplete="off"
                  @keyup.enter="confirmDelete"
                />
                <button type="button" class="pw-toggle" @click="showPw = !showPw">
                  <i :class="showPw ? 'fa-regular fa-eye-slash' : 'fa-regular fa-eye'"></i>
                </button>
              </div>
              <p v-if="deleteError" class="pw-error"><i class="fa-solid fa-circle-exclamation"></i> {{ deleteError }}</p>
            </div>
          </div>
          <div class="del-modal-footer">
            <button class="del-modal-btn del-modal-btn--cancel" @click="closePasswordModal" :disabled="deleting">Cancel</button>
            <button class="del-modal-btn del-modal-btn--confirm" @click="confirmDelete" :disabled="deleting || !adminPassword">
              <i v-if="deleting" class="fa-solid fa-spinner fa-spin"></i>
              <i v-else class="fa-solid fa-trash-can"></i>
              {{ deleting ? 'Deleting…' : 'Confirm Delete' }}
            </button>
          </div>
        </div>
      </div>
    </transition>

    <!-- ── SUCCESS CONFIRMATION MODAL ── -->
    <transition name="modal-fade">
      <div v-if="successModal" class="modal-backdrop" @click.self="closeSuccessModal">
        <div class="success-modal">
          <div class="success-modal-icon-ring">
            <div class="success-modal-icon">
              <i class="fa-solid fa-circle-check"></i>
            </div>
          </div>
          <div class="success-modal-body">
            <h3 class="success-modal-title">Successfully Deleted</h3>
            <p class="success-modal-desc">
              <strong>{{ deletedCount }}</strong>
              sale receipt{{ deletedCount !== 1 ? 's have' : ' has' }} been permanently deleted.
              This action cannot be undone.
            </p>

            <div class="success-summary-chip">
              <div class="success-summary-icon">
                <i class="fa-solid fa-trash-can"></i>
              </div>
              <div class="success-summary-info">
                <p class="success-summary-label">Deleted Receipts</p>
                <p class="success-summary-val">{{ deletedCount }} record{{ deletedCount !== 1 ? 's' : '' }} removed</p>
              </div>
              <span class="success-summary-badge">Done</span>
            </div>
          </div>
          <div class="success-modal-footer">
            <button class="success-modal-btn" @click="closeSuccessModal">
              <i class="fa-solid fa-check"></i> Got it
            </button>
          </div>
        </div>
      </div>
    </transition>
  </Layout>
</template>

<script setup>
import { ref, computed, watch, onMounted, onUnmounted, nextTick } from 'vue'
import { RouterLink, useRoute, useRouter } from 'vue-router'
import Layout from '@/components/Layout.vue'
import api from '@/api/axios'
import { useAuthStore } from '@/stores/auth'

const route  = useRoute()
const router = useRouter()

// Role-aware wording in the delete modal (admins use their own password,
// a Cashier needs an administrator to enter theirs).
const authStore = useAuthStore()
const isAdmin   = computed(() => authStore.user?.role === 'Administrator')

/* ────────────────────────────────────────────────────────────
   HELPERS
──────────────────────────────────────────────────────────── */
const formatAmount = v =>
  Number(v || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 })
const receiptNo = s => `SR-${String(s.SaleID).padStart(5, '0')}`

const pad = n => String(n).padStart(2, '0')
const toDayStr = d => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`
const toMonthStr = d => `${d.getFullYear()}-${pad(d.getMonth() + 1)}`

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
  const mon = d => d.toLocaleDateString('en-US', { month: 'short' })
  if (startStr === endStr) return `${mon(s)} ${s.getDate()}, ${s.getFullYear()}`
  if (s.getFullYear() !== e.getFullYear()) {
    return `${mon(s)} ${s.getDate()}, ${s.getFullYear()} – ${mon(e)} ${e.getDate()}, ${e.getFullYear()}`
  }
  if (s.getMonth() !== e.getMonth()) return `${mon(s)} ${s.getDate()} – ${mon(e)} ${e.getDate()}, ${e.getFullYear()}`
  return `${mon(s)} ${s.getDate()} – ${e.getDate()}, ${e.getFullYear()}`
}
// "Nov 8, 2026" (range picker From / To boxes)
const formatShortDate = dayStr =>
  new Date(`${dayStr}T00:00:00`).toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' })
// "Nov 2026" (range-of-months From / To boxes)
const formatMonthKey = ym =>
  new Date(`${ym}-01T00:00:00`).toLocaleDateString('en-US', { month: 'short', year: 'numeric' })

/* ────────────────────────────────────────────────────────────
   STICKY BLOCK + BACK TO TOP
   Desktop: the summary cards + search + period pin to the VERY top of
   the scrolling area. Tablet / phone: only the toolbar pins (CSS).
   The app shell's scroll area has its own top padding; a sticky element
   would stop that far below the top edge, leaving a strip where rows
   show through. We find the scrolling parent and pull --sticky-top up by
   that padding, then self-correct after the first real scroll.
──────────────────────────────────────────────────────────── */
const pageRef    = ref(null)
const stickyRef  = ref(null)
const toolbarRef = ref(null)   // the search + period card (pinned on tablet / phone)
const tableRef   = ref(null)   // the table card (the pager scrolls back to it)
const isStuck    = ref(false)
const showTop    = ref(false)

let scrollEl      = null   // the shell's scrolling element (null = the window scrolls)
let stickyTop     = 0
let calibrations  = 0
let scrollTicking = false

function findScrollParent(el) {
  let node = el?.parentElement
  while (node && node !== document.body && node !== document.documentElement) {
    if (/(auto|scroll|overlay)/.test(getComputedStyle(node).overflowY)) return node
    node = node.parentElement
  }
  return null
}
const scrollOffset = () => (scrollEl ? scrollEl.scrollTop : window.scrollY)
const viewportTop  = () => (scrollEl ? scrollEl.getBoundingClientRect().top + scrollEl.clientTop : 0)

function applyStickyTop(px) {
  stickyTop = px
  pageRef.value?.style.setProperty('--sticky-top', `${px}px`)
}

function syncSticky() {
  const sticky = stickyRef.value
  const cs = sticky ? getComputedStyle(sticky) : null
  // On tablet / phone the block dissolves (display: contents), so there is nothing to measure.
  if (!sticky || cs.display === 'contents' || cs.position !== 'sticky') { isStuck.value = false; return }

  const gap      = sticky.getBoundingClientRect().top - viewportTop()
  const scrolled = scrollOffset()
  isStuck.value = scrolled > 0 && gap <= 1

  // Far enough down that the block is certainly pinned, yet a gap remains: close it.
  if (scrolled > 250 && Math.abs(gap) > 1 && Math.abs(gap) < 160 && calibrations < 4) {
    calibrations++
    applyStickyTop(stickyTop - gap)
    requestAnimationFrame(syncSticky)
  }
}

function onScrollSticky() {
  if (scrollTicking) return
  scrollTicking = true
  requestAnimationFrame(() => {
    scrollTicking = false
    syncSticky()
    showTop.value = scrollOffset() > 400
  })
}

function scrollToTop(e) {
  // Let go of focus first: the button hides itself once the page is back at the top.
  e?.currentTarget?.blur?.()
  const smooth = !(window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches)
  const opts = { top: 0, behavior: smooth ? 'smooth' : 'auto' }
  if (scrollEl) scrollEl.scrollTo(opts)
  else window.scrollTo(opts)
}

/* Scrolls back to the top of the table (used by the pager), stopping just
   below whatever is pinned: the whole block on desktop, the toolbar on tablet / phone. */
async function scrollToTable() {
  await nextTick()
  const el = tableRef.value
  if (!el) return
  const sticky = stickyRef.value
  let offset = 0
  if (sticky) {
    const cs = getComputedStyle(sticky)
    if (cs.position === 'sticky') offset = sticky.offsetHeight
    else if (cs.display === 'contents') offset = toolbarRef.value?.offsetHeight || 0
  }
  el.style.scrollMarginTop = `${offset + 12}px`
  const reduce = window.matchMedia?.('(prefers-reduced-motion: reduce)').matches
  el.scrollIntoView({ behavior: reduce ? 'auto' : 'smooth', block: 'start' })
}

function initStickyTop() {
  calibrations = 0
  const padTop = scrollEl ? parseFloat(getComputedStyle(scrollEl).paddingTop) || 0 : 0
  applyStickyTop(-padTop)
}

function onResizeSticky() { initStickyTop(); syncSticky() }

function teardownSticky() {
  (scrollEl || window).removeEventListener('scroll', onScrollSticky)
  window.removeEventListener('resize', onResizeSticky)
  window.removeEventListener('orientationchange', onResizeSticky)
}

function setupSticky() {
  teardownSticky()
  scrollEl = findScrollParent(pageRef.value)
  ;(scrollEl || window).addEventListener('scroll', onScrollSticky, { passive: true })
  window.addEventListener('resize', onResizeSticky)
  window.addEventListener('orientationchange', onResizeSticky)
  initStickyTop()
  syncSticky()
  showTop.value = scrollOffset() > 400
}

/* ────────────────────────────────────────────────────────────
   LOAD
   NOTE: the whole list is loaded once and the date filter below runs in
   the browser (on each receipt's SaleDate). When the backend is ready, the
   same period (periodRange: { start, end } or null for "All time") can be
   sent as query params instead.
──────────────────────────────────────────────────────────── */
const sales     = ref([])
const loading   = ref(true)
const loadError = ref('')

async function loadSales() {
  loading.value = true
  loadError.value = ''
  try {
    const res = await api.get('/api/sales')
    sales.value = res.data.map(s => {
      const d = new Date(s.SaleDate)
      const mapped = {
        ...s,
        formatted_date: s.SaleDate,
        CustomerName: s.CustomerName || 'Unknown',
        ClerkName: s.ClerkName || 'Unknown',
        _date: d,
        // Local 'YYYY-MM-DD' of the sale, used by the day / month / year / range filter.
        _day: Number.isNaN(d.getTime()) ? '' : toDayStr(d),
      }
      // One lowercase string per receipt, built once, so typing in the
      // search box stays fast even with thousands of receipts.
      mapped._hay = [
        receiptNo(mapped), String(mapped.SaleID), mapped.CustomerName, mapped.ClerkName,
        mapped.PaymentMethod, mapped.Status, mapped.formatted_date,
        String(Number(mapped.TotalAmount)), formatAmount(mapped.TotalAmount),
      ].join(' ').toLowerCase()
      return mapped
    })
  } catch (err) {
    console.error('Failed to load sales:', err)
    loadError.value = 'We couldn’t load the sales receipts. Check your connection and try again.'
  } finally {
    loading.value = false
  }
}

/* ────────────────────────────────────────────────────────────
   PERIOD STATE (same model as the Reports page)
   The bar picks a UNIT (Day / Month / Year). Inside the calendar dropdown a
   switch then picks ONE of that unit or a RANGE of them. "All time" shows
   every receipt. Internally: mode is 'day' | 'month' | 'year' | 'range' | 'all'
   and rangeUnit remembers what a range is made of.
──────────────────────────────────────────────────────────── */
const MODES = [
  { key: 'day',   label: 'Day' },
  { key: 'month', label: 'Month' },
  { key: 'year',  label: 'Year' },
]

const today             = new Date()
const currentDayValue   = toDayStr(today)    // 'YYYY-MM-DD'
const currentMonthValue = toMonthStr(today)  // 'YYYY-MM'
const currentYear       = today.getFullYear()
const yearOptions       = Array.from({ length: 12 }, (_, i) => currentYear - i) // newest first (a clean 3 × 4 grid)
const minYear           = yearOptions[yearOptions.length - 1]
const MIN_DATE          = `${minYear}-01-01`

const lastDays = n => ({ start: shiftDayStr(currentDayValue, -(n - 1)), end: currentDayValue })

// Default view: this month (same as before).
const mode          = ref('month')
const lastUnit      = ref('month') // the unit to come back to after "All time"
const selectedDay   = ref(currentDayValue)
const selectedMonth = ref(currentMonthValue)
const selectedYear  = ref(currentYear)
// Range mode: inclusive start / end days, 'YYYY-MM-DD'. Starts as the last 30 days.
const rangeStart    = ref(lastDays(30).start)
const rangeEnd      = ref(lastDays(30).end)
// What a range is made of: days, months or years (only used while mode is 'range').
const rangeUnit     = ref('day')

const rangeDays        = computed(() => Math.max(1, dayDiff(rangeStart.value, rangeEnd.value) + 1))
const rangeMonthsCount = computed(() => monthIdxOf(rangeEnd.value.slice(0, 7)) - monthIdxOf(rangeStart.value.slice(0, 7)) + 1)
const rangeYearsCount  = computed(() => Number(rangeEnd.value.slice(0, 4)) - Number(rangeStart.value.slice(0, 4)) + 1)

// The unit that is on (null while "All time" is showing).
const unitNow   = computed(() => (mode.value === 'range' ? rangeUnit.value : mode.value === 'all' ? null : mode.value))
const labelUnit = computed(() => unitNow.value || lastUnit.value)
const singleBtnLabel = computed(() => `One ${labelUnit.value}`)
const rangeBtnLabel  = computed(() => `Range of ${labelUnit.value}s`)

// "30 days" / "3 months" / "2 years": how far the ‹ › buttons move a range.
const rangeStepText = computed(() => {
  if (rangeUnit.value === 'year')  return `${rangeYearsCount.value} ${rangeYearsCount.value === 1 ? 'year' : 'years'}`
  if (rangeUnit.value === 'month') return `${rangeMonthsCount.value} ${rangeMonthsCount.value === 1 ? 'month' : 'months'}`
  return `${rangeDays.value} ${rangeDays.value === 1 ? 'day' : 'days'}`
})

const modeNoun     = computed(() => ({ day: 'day', month: 'month', year: 'year', range: 'range', all: 'period' }[mode.value]))
const currentLabel = computed(() => ({ day: 'Today', month: 'This month', year: 'This year' }[mode.value] || 'Today'))

const canGoNext = computed(() => {
  if (mode.value === 'all')   return false
  if (mode.value === 'year')  return selectedYear.value < currentYear
  if (mode.value === 'month') return !!selectedMonth.value && selectedMonth.value < currentMonthValue
  if (mode.value === 'range') return !!rangeEnd.value && rangeEnd.value < currentDayValue
  return !!selectedDay.value && selectedDay.value < currentDayValue
})
const canGoPrev = computed(() => {
  if (mode.value === 'all')   return false
  if (mode.value === 'year')  return selectedYear.value > minYear
  if (mode.value === 'month') return !!selectedMonth.value
  if (mode.value === 'range') return !!rangeStart.value && rangeStart.value > MIN_DATE
  return !!selectedDay.value
})
// For Range this means "the range reaches today", so it is still in progress.
const isCurrentPeriod = computed(() => !canGoNext.value)

/* Slides a range by its own size, in its own unit (days / whole months / whole years).
   delta -1 = the range right before, +1 = the next one. Clamped between MIN_DATE and today. */
function rangeShifted(delta) {
  if (!delta) return { start: rangeStart.value, end: rangeEnd.value }
  const unit = rangeUnit.value

  if (unit === 'year') {
    const n = rangeYearsCount.value
    let endY = Number(rangeEnd.value.slice(0, 4)) + delta * n
    if (endY > currentYear) endY = currentYear
    let startY = endY - (n - 1)
    if (startY < minYear) {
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
    if (startIdx < minYear * 12) {
      startIdx = minYear * 12
      endIdx = Math.min(startIdx + (n - 1), curIdx)
    }
    let end = idxLast(endIdx)
    if (end > currentDayValue) end = currentDayValue
    return { start: idxFirst(startIdx), end }
  }

  const len = rangeDays.value
  let start = shiftDayStr(rangeStart.value, delta * len)
  let end = shiftDayStr(rangeEnd.value, delta * len)
  if (end > currentDayValue) { end = currentDayValue; start = shiftDayStr(end, -(len - 1)) }
  if (start < MIN_DATE) { start = MIN_DATE; end = shiftDayStr(start, len - 1) }
  return { start, end }
}

// "2026" / "2024 – 2026" for years, "Jan – Mar 2026" for months, otherwise the normal date span.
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
    const m = d => d.toLocaleDateString('en-US', { month: 'short' })
    if (a.getFullYear() === b.getFullYear()) return `${m(a)} – ${m(b)} ${b.getFullYear()}`
    return `${m(a)} ${a.getFullYear()} – ${m(b)} ${b.getFullYear()}`
  }
  return formatDateSpan(s, e)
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
  } else if (m === 'day') {
    // A single day is a poor range, so Day → Range shows the 7 days ending that day.
    end = selectedDay.value
    start = shiftDayStr(end, -6)
  } else {
    return lastDays(30)
  }
  if (end > currentDayValue) end = currentDayValue
  if (start > end) start = end
  return { start, end }
}

// Keeps the pickers pointing at the same moment in time when the
// person switches Day / Month / Year / Range, instead of jumping back to "now".
function syncPickers(from) {
  if (from === 'day' && selectedDay.value) {
    selectedMonth.value = selectedDay.value.slice(0, 7)
    selectedYear.value  = Number(selectedDay.value.slice(0, 4))
  } else if (from === 'month' && selectedMonth.value) {
    selectedYear.value = Number(selectedMonth.value.slice(0, 4))
    selectedDay.value  = selectedMonth.value === currentMonthValue ? currentDayValue : `${selectedMonth.value}-01`
  } else if (from === 'year') {
    const y = selectedYear.value
    selectedMonth.value = y === currentYear ? currentMonthValue : `${y}-01`
    selectedDay.value   = y === currentYear ? currentDayValue   : `${y}-01-01`
  } else if (from === 'range' && rangeEnd.value) {
    // Leaving Range: land on the range's last day so the person stays in the same moment.
    selectedDay.value   = rangeEnd.value
    selectedMonth.value = rangeEnd.value.slice(0, 7)
    selectedYear.value  = Number(rangeEnd.value.slice(0, 4))
  }
}

/* keepPicker = true is used by the One / Range switch inside the dropdown:
   the dropdown stays open and re-opens on the right grid. */
function setMode(next, keepPicker = false) {
  if (mode.value === next) return
  if (!keepPicker) closePicker()
  if (next === 'range') {
    const span = spanOf(mode.value)
    rangeStart.value = span.start
    rangeEnd.value = span.end
  }
  syncPickers(mode.value)
  if (next === 'day' || next === 'month' || next === 'year') lastUnit.value = next
  mode.value = next
  if (keepPicker && pickerOpen.value) initPickerView()
}

/* Unit buttons (Day / Month / Year). While a range is showing they keep it a
   range and only change what it is made of. */
function setUnit(u) {
  if (unitNow.value === u) return
  if (mode.value === 'range') return setRangeUnit(u)
  return setMode(u)
}

/* One / Range switch (lives inside the dropdown). */
function setSpan(kind, keepPicker = false) {
  if (kind === 'range') {
    if (mode.value === 'range') return
    rangeUnit.value = unitNow.value || lastUnit.value
    return setMode('range', keepPicker)
  }
  if (mode.value === 'range') return setMode(rangeUnit.value, keepPicker)
}

// Re-cuts the current range so it starts / ends on whole months or whole years.
function setRangeUnit(u) {
  if (rangeUnit.value === u) return
  closePicker()
  rangeUnit.value = u
  let s = rangeStart.value
  let e = rangeEnd.value
  if (u === 'month') {
    s = `${s.slice(0, 7)}-01`
    e = lastDayOfMonth(e.slice(0, 7))
  } else if (u === 'year') {
    s = `${s.slice(0, 4)}-01-01`
    e = `${e.slice(0, 4)}-12-31`
  }
  if (e > currentDayValue) e = currentDayValue
  rangeStart.value = s
  rangeEnd.value = e
}

function shiftPeriod(delta) {
  if (delta > 0 && !canGoNext.value) return
  if (delta < 0 && !canGoPrev.value) return

  if (mode.value === 'year') {
    selectedYear.value += delta
  } else if (mode.value === 'month') {
    const [yy, mm] = selectedMonth.value.split('-').map(Number)
    selectedMonth.value = toMonthStr(new Date(yy, mm - 1 + delta, 1))
  } else if (mode.value === 'range') {
    // Slide the whole range by its own size, keeping it the same size.
    const r = rangeShifted(delta)
    rangeStart.value = r.start
    rangeEnd.value = r.end
  } else {
    const d = new Date(`${selectedDay.value}T00:00:00`)
    d.setDate(d.getDate() + delta)
    selectedDay.value = toDayStr(d)
  }
}

function goCurrent() {
  selectedDay.value   = currentDayValue
  selectedMonth.value = currentMonthValue
  selectedYear.value  = currentYear
}

// Show every receipt, whatever the date.
function setAll() {
  closePicker(true)
  if (mode.value === 'all') return
  if (unitNow.value) lastUnit.value = unitNow.value
  mode.value = 'all'
}

// The inclusive day span being shown, or null for "All time".
const periodRange = computed(() => {
  if (mode.value === 'all') return null
  if (mode.value === 'day') return { start: selectedDay.value, end: selectedDay.value }
  if (mode.value === 'month') return { start: `${selectedMonth.value}-01`, end: lastDayOfMonth(selectedMonth.value) }
  if (mode.value === 'year') return { start: `${selectedYear.value}-01-01`, end: `${selectedYear.value}-12-31` }
  return { start: rangeStart.value, end: rangeEnd.value }
})
const periodKey = computed(() => (periodRange.value ? `${periodRange.value.start}_${periodRange.value.end}` : 'all'))

const pickerLabel = computed(() => {
  if (mode.value === 'all') return 'All time'
  if (mode.value === 'year') return String(selectedYear.value)
  if (mode.value === 'month') {
    const [y, m] = (selectedMonth.value || currentMonthValue).split('-').map(Number)
    return `${MONTH_NAMES[m - 1]} ${y}`
  }
  if (mode.value === 'range') return formatRangeLabel(rangeStart.value, rangeEnd.value)
  const d = new Date(`${selectedDay.value || currentDayValue}T00:00:00`)
  return d.toLocaleDateString('en-US', { month: 'long', day: 'numeric', year: 'numeric' })
})
// Shown in the "Showing" card and the empty state.
const selectedPeriodLabel = computed(() => pickerLabel.value)

/* ────────────────────────────────────────────────────────────
   CALENDAR PICKER  (custom popover: days → months → years; same as Reports)
   Day mode picks a day. Range of days: tap a start day, then an end day.
   Range of months: the months grid, tap a start month, then an end month.
   Range of years: the years grid. (Tapping an earlier one second just swaps
   them.) The range is applied on the second tap. On phones it opens as a
   bottom sheet (CSS only).
──────────────────────────────────────────────────────────── */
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
// Holds 'YYYY-MM-DD' for days, 'YYYY-MM' for months and 'YYYY' for years.
const pkDraftStart = ref(null)
const pkHoverKey   = ref(null)

const pickerDaysMode = computed(() => mode.value === 'day' || (mode.value === 'range' && rangeUnit.value === 'day'))
const rangeOfMonths  = computed(() => mode.value === 'range' && rangeUnit.value === 'month')
const rangeOfYears   = computed(() => mode.value === 'range' && rangeUnit.value === 'year')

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
  if (rangeUnit.value === 'month') return draft ? 'Now tap the end month.' : 'Tap a start month, then an end month.'
  return draft ? 'Now tap the end date.' : 'Tap a start date, then an end date.'
})

// Key kept while picking: 'YYYY' for years, 'YYYY-MM' for months, 'YYYY-MM-DD' otherwise.
function pkKeyOf(dayStr) {
  if (rangeUnit.value === 'year') return dayStr.slice(0, 4)
  if (rangeUnit.value === 'month') return dayStr.slice(0, 7)
  return dayStr
}
function pkFmt(key) {
  if (rangeUnit.value === 'year') return key.slice(0, 4)
  if (rangeUnit.value === 'month') return formatMonthKey(key.slice(0, 7))
  return formatShortDate(key)
}
const pkRangeFrom = computed(() => pkFmt(pkDraftStart.value || pkKeyOf(rangeStart.value)))
const pkRangeTo = computed(() => {
  if (!pkDraftStart.value) return pkFmt(pkKeyOf(rangeEnd.value))
  const h = pkHoverKey.value
  const distinct = rangeUnit.value === 'day' ? h !== pkDraftStart.value : true
  return h && distinct ? pkFmt(h) : 'Pick end'
})

// Sets the grid (days / months / years) the dropdown opens on for the current mode.
// Also used when the One / Range switch changes the mode while the dropdown is open.
function initPickerView() {
  pkDraftStart.value = null
  pkHoverKey.value = null
  if (pickerDaysMode.value) {
    const src = mode.value === 'range' ? (rangeEnd.value || currentDayValue) : (selectedDay.value || currentDayValue)
    const [y, m] = src.split('-').map(Number)
    browseYear.value = y
    browseMonth.value = m - 1
    pickerView.value = 'days'
  } else if (rangeOfYears.value) {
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
  // From "All time", open on the last unit so there is a grid to pick from.
  if (mode.value === 'all') setMode(lastUnit.value, true)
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
}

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

// Hover previews (only while waiting for the end of a range).
function pkHover(key) {
  if (mode.value !== 'range' || rangeUnit.value !== 'day' || !pkDraftStart.value) return
  pkHoverKey.value = key
}
function pkHoverMonth(key) {
  if (!rangeOfMonths.value || !pkDraftStart.value) return
  pkHoverKey.value = key
}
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

  // Range mode: the band to paint. While waiting for the end it follows the cursor.
  let ra = ''
  let rb = ''
  if (rangeMode) {
    if (pkDraftStart.value) {
      const x = pkDraftStart.value
      const h = pkHoverKey.value || x
      ra = h < x ? h : x
      rb = h < x ? x : h
    } else {
      ra = rangeStart.value
      rb = rangeEnd.value
    }
  }

  for (let d = 1; d <= count; d++) {
    const key = `${y}-${pad(m + 1)}-${pad(d)}`
    out.push({
      key, d,
      title: new Date(y, m, d).toLocaleDateString('en-US', { weekday: 'long', month: 'long', day: 'numeric', year: 'numeric' }),
      future: key > currentDayValue,
      today: key === currentDayValue,
      selected: rangeMode ? key === ra || key === rb : (mode.value === 'day' && key === selectedDay.value),
      inRange: rangeMode && key > ra && key < rb,
      edge: rangeMode && ra !== rb ? (key === ra ? 'start' : key === rb ? 'end' : '') : '',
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
      : mode.value === 'range'
        ? (rangeOfMonths.value ? key === ra || key === rb : (key >= (rangeStart.value || '').slice(0, 7) && key <= (rangeEnd.value || '').slice(0, 7)))
      : false
    return {
      key, m, label,
      title: `${MONTH_NAMES[m]} ${browseYear.value}`,
      future: key > currentMonthValue,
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
  return [...yearOptions].reverse().map(y => ({
    y,
    today: y === currentYear,
    selected: rangeOfYears.value ? y === ra || y === rb : mode.value === 'year' ? y === selectedYear.value : y === browseYear.value,
    inRange: rangeOfYears.value && y > ra && y < rb,
    edge: rangeOfYears.value && ra !== rb ? (y === ra ? 'start' : y === rb ? 'end' : '') : '',
  }))
})

function pkPickDay(key) {
  if (mode.value === 'range') {
    // First tap = start, second tap = end (earlier one second just swaps them).
    if (!pkDraftStart.value) {
      pkDraftStart.value = key
      pkHoverKey.value = key
      return
    }
    const a = pkDraftStart.value
    rangeStart.value = key < a ? key : a
    rangeEnd.value = key < a ? a : key
    closePicker(true)
    return
  }
  selectedDay.value = key
  closePicker(true)
}
function pkPickMonth(m) {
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
    return
  }
  if (pickerDaysMode.value) {
    // Day / range of days: choosing a month just opens its days.
    browseMonth.value = m
    pickerView.value = 'days'
    return
  }
  selectedMonth.value = `${browseYear.value}-${pad(m + 1)}`
  closePicker(true)
}
function pkPickYear(y) {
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
    return
  }
  if (mode.value === 'year') {
    selectedYear.value = y
    closePicker(true)
    return
  }
  // Day / Month / Range of days or months: choosing a year opens its months.
  browseYear.value = y
  if (pickerDaysMode.value && y === currentYear && browseMonth.value > today.getMonth()) browseMonth.value = today.getMonth()
  pickerView.value = 'months'
}
function pkGoCurrent() {
  closePicker(true)
  goCurrent()
}
function pkAllTime() { setAll() }

/* ────────────────────────────────────────────────────────────
   SEARCH
   - Every word must match somewhere on the receipt (receipt no.,
     customer, clerk, payment, status, date, amount).
   - "sr-85", "85" and "00085" all find SR-00085.
   - While searching, the period filter is ignored so an older
     receipt can always be found.
──────────────────────────────────────────────────────────── */
const search = ref('')
const searchInput = ref(null)

const tokens = computed(() =>
  search.value.trim().toLowerCase().split(/\s+/).map(t => t.replace(/^₱/, '')).filter(Boolean)
)
const isSearching = computed(() => tokens.value.length > 0)

function matchToken(s, t) {
  if (s._hay.includes(t)) return true
  const m = t.match(/^sr-?0*(\d+)$/)
  return !!m && String(s.SaleID) === m[1]
}

/* Splits text into [{ t, m }] so matches can be wrapped in <mark>. */
function segments(text) {
  const str = String(text ?? '')
  if (!tokens.value.length) return [{ t: str, m: false }]
  const lower = str.toLowerCase()
  const ranges = []
  for (const t of tokens.value) {
    let i = 0
    while ((i = lower.indexOf(t, i)) !== -1) { ranges.push([i, i + t.length]); i += t.length }
  }
  if (!ranges.length) return [{ t: str, m: false }]
  ranges.sort((a, b) => a[0] - b[0])
  const merged = [ranges[0].slice()]
  for (const [a, b] of ranges.slice(1)) {
    const last = merged[merged.length - 1]
    if (a <= last[1]) last[1] = Math.max(last[1], b)
    else merged.push([a, b])
  }
  const out = []
  let pos = 0
  for (const [a, b] of merged) {
    if (a > pos) out.push({ t: str.slice(pos, a), m: false })
    out.push({ t: str.slice(a, b), m: true })
    pos = b
  }
  if (pos < str.length) out.push({ t: str.slice(pos), m: false })
  return out
}

function clearSearch() { search.value = ''; searchInput.value?.focus() }

/* "/" jumps to the search box from anywhere (unless typing in a field).
   Esc closes the date picker / the phone sort menu first. */
function onGlobalKey(e) {
  if (e.key === 'Escape') {
    if (pickerOpen.value) { closePicker(true); return }
    if (sortOpen.value) { closeSort(); sortTrigger.value?.focus(); return }
  }
  if (e.key !== '/' || e.ctrlKey || e.metaKey || e.altKey) return
  if (sortOpen.value || pickerOpen.value) return
  const tag = document.activeElement?.tagName
  if (['INPUT', 'TEXTAREA', 'SELECT'].includes(tag)) return
  e.preventDefault()
  searchInput.value?.focus()
}

/* ────────────────────────────────────────────────────────────
   FILTER + SORT + PAGE
──────────────────────────────────────────────────────────── */
const filteredSales = computed(() => {
  if (isSearching.value) {
    return sales.value.filter(s => tokens.value.every(t => matchToken(s, t)))
  }
  const r = periodRange.value
  if (!r) return sales.value
  return sales.value.filter(s => s._day && s._day >= r.start && s._day <= r.end)
})

const sortKey = ref('date')
const sortDir = ref('desc')

function setSort(key) {
  if (sortKey.value === key) sortDir.value = sortDir.value === 'asc' ? 'desc' : 'asc'
  else { sortKey.value = key; sortDir.value = key === 'customer' ? 'asc' : 'desc' }
}
function sortIcon(key) {
  if (sortKey.value !== key) return 'fa-solid fa-sort sort-icon'
  return sortDir.value === 'asc' ? 'fa-solid fa-sort-up sort-icon sort-icon--on' : 'fa-solid fa-sort-down sort-icon sort-icon--on'
}

// Phone sort: one value that maps onto sortKey + sortDir.
const sortChoice = computed({
  get: () => `${sortKey.value}-${sortDir.value}`,
  set: (v) => {
    const [k, d] = String(v).split('-')
    sortKey.value = k
    sortDir.value = d
  },
})

/* ── Phone sort dropdown (small custom menu, replaces the native <select> list) ── */
const sortOpen    = ref(false)
const sortTrigger = ref(null)
const menuEl      = ref(null)
const menuPos     = ref({ up: false, style: {} })
const MENU_W      = 232
const MENU_EST_H  = 300

const sortOptions = [
  { value: 'date-desc',     label: 'Newest first',        icon: 'fa-regular fa-calendar' },
  { value: 'date-asc',      label: 'Oldest first',        icon: 'fa-regular fa-calendar' },
  { value: 'amount-desc',   label: 'Amount: high to low', icon: 'fa-solid fa-peso-sign' },
  { value: 'amount-asc',    label: 'Amount: low to high', icon: 'fa-solid fa-peso-sign' },
  { value: 'customer-asc',  label: 'Customer: A to Z',    icon: 'fa-solid fa-arrow-down-a-z' },
  { value: 'customer-desc', label: 'Customer: Z to A',    icon: 'fa-solid fa-arrow-down-z-a' },
]
const sortLabel = computed(() => sortOptions.find(o => o.value === sortChoice.value)?.label || 'Sort')

// Place the menu under the Sort button (right-aligned). Flips above it if there is more room there.
function placeMenu() {
  const r = sortTrigger.value?.getBoundingClientRect()
  if (!r) return
  const vw = window.innerWidth
  const vh = window.innerHeight
  const below = vh - r.bottom - 12
  const above = r.top - 12
  const up = below < MENU_EST_H && above > below
  const space = up ? above : below
  menuPos.value = {
    up,
    style: {
      width: Math.min(MENU_W, vw - 24) + 'px',
      right: Math.max(12, vw - r.right) + 'px',
      maxHeight: Math.max(160, space - 6) + 'px',
      ...(up ? { bottom: vh - r.top + 6 + 'px' } : { top: r.bottom + 6 + 'px' }),
    },
  }
}
function toggleSort() {
  if (sortOpen.value) { closeSort(); return }
  placeMenu()
  sortOpen.value = true
}
function closeSort() { sortOpen.value = false }
function chooseSort(value) {
  sortChoice.value = value
  closeSort()
  sortTrigger.value?.focus()
}
// Arrow keys move through the options
function onMenuKey(e) {
  if (!['ArrowDown', 'ArrowUp', 'Home', 'End'].includes(e.key)) return
  e.preventDefault()
  const items = Array.from(menuEl.value?.querySelectorAll('.sort-opt') || [])
  if (!items.length) return
  const i = items.indexOf(document.activeElement)
  let next = i
  if (e.key === 'ArrowDown') next = i < items.length - 1 ? i + 1 : 0
  else if (e.key === 'ArrowUp') next = i > 0 ? i - 1 : items.length - 1
  else if (e.key === 'Home') next = 0
  else next = items.length - 1
  items[next].focus()
}
// The menu is fixed to the screen, so close it if the page moves underneath it.
function onScrollClose(e) {
  if (menuEl.value && menuEl.value.contains(e.target)) return
  closeSort()
}
watch(sortOpen, async (open) => {
  if (open) {
    window.addEventListener('resize', closeSort)
    window.addEventListener('scroll', onScrollClose, true)
    await nextTick()
    menuEl.value?.querySelector('.sort-opt--on')?.focus()
  } else {
    window.removeEventListener('resize', closeSort)
    window.removeEventListener('scroll', onScrollClose, true)
  }
})

const sortedSales = computed(() => {
  const dir = sortDir.value === 'asc' ? 1 : -1
  const list = filteredSales.value.slice()
  list.sort((a, b) => {
    if (sortKey.value === 'amount')   return (Number(a.TotalAmount) - Number(b.TotalAmount)) * dir
    if (sortKey.value === 'customer') return String(a.CustomerName).localeCompare(String(b.CustomerName)) * dir
    return (a.SaleID - b.SaleID) * dir // date: newest receipt = highest id
  })
  return list
})

const page     = ref(1)
const pageSize = ref(25)
const totalPages = computed(() => Math.max(1, Math.ceil(sortedSales.value.length / pageSize.value)))
const pagedSales = computed(() => {
  const start = (page.value - 1) * pageSize.value
  return sortedSales.value.slice(start, start + pageSize.value)
})
const rangeStartN = computed(() => (sortedSales.value.length ? (page.value - 1) * pageSize.value + 1 : 0))
const rangeEndN   = computed(() => Math.min(page.value * pageSize.value, sortedSales.value.length))

// Page buttons: 1 … 4 5 6 … 12  (with "…" gaps for long lists), same as Product List
const pageItems = computed(() => {
  const total = totalPages.value, cur = page.value
  if (total <= 7) return Array.from({ length: total }, (_, i) => i + 1)
  const items = [1]
  const start = Math.max(2, cur - 1)
  const end   = Math.min(total - 1, cur + 1)
  if (start > 2) items.push('…')
  for (let i = start; i <= end; i++) items.push(i)
  if (end < total - 1) items.push('…')
  items.push(total)
  return items
})

function goToPage(n) {
  const next = Math.min(Math.max(1, n), totalPages.value)
  if (next === page.value) return
  page.value = next
  scrollToTable()
}

const stats = computed(() => {
  const paid = filteredSales.value.filter(s => s.Status === 'Paid')
  const total = paid.reduce((sum, s) => sum + Number(s.TotalAmount || 0), 0)
  return { total, average: paid.length ? total / paid.length : 0 }
})

// Summary cards show real numbers only once the data is in.
const showStats = computed(() => !loading.value && !loadError.value)

// "20 paid · 5 voided" hint under the Receipts number
const statusHint = computed(() => {
  const list = filteredSales.value
  if (!list.length) return 'No receipts'
  const paid = list.filter(s => s.Status === 'Paid').length
  const voided = list.length - paid
  return voided ? `${paid} paid · ${voided} voided` : `${paid} paid`
})

/* Back to page 1 whenever the result set changes. */
watch([search, periodKey, sortKey, sortDir, pageSize], () => { page.value = 1 })

/* ────────────────────────────────────────────────────────────
   SELECTION (applies to the rows on the current page only,
   so "select all" can never grab receipts you can't see)
──────────────────────────────────────────────────────────── */
const selectedSales = ref([])
const allPageSelected = computed(() =>
  pagedSales.value.length > 0 && pagedSales.value.every(s => selectedSales.value.includes(s.SaleID))
)
const somePageSelected = computed(() =>
  !allPageSelected.value && pagedSales.value.some(s => selectedSales.value.includes(s.SaleID))
)
function toggleSelectAll() {
  selectedSales.value = allPageSelected.value ? [] : pagedSales.value.map(s => s.SaleID)
}
function toggleOne(id) {
  selectedSales.value = selectedSales.value.includes(id)
    ? selectedSales.value.filter(x => x !== id)
    : [...selectedSales.value, id]
}
// Used by the floating bar's Cancel button.
function clearSelection() { selectedSales.value = [] }
watch([search, periodKey, sortKey, sortDir, pageSize, page], () => { selectedSales.value = [] })

/* Click anywhere on a row to open it (checkbox / link clicks keep their own behavior). */
function onRowClick(e, sale) {
  if (e.target.closest('a, label, input, button')) return
  router.push(`/sales/${sale.SaleID}`)
}

/* ────────────────────────────────────────────────────────────
   HIGHLIGHT (arriving from a "New Sale" notification)
──────────────────────────────────────────────────────────── */
const highlightedSaleId = ref(null)
let highlightTimer = null

async function applyHighlightFromQuery() {
  const saleId = route.query.highlightSale
  if (!saleId) return
  const match = sales.value.find(s => String(s.SaleID) === String(saleId))
  if (!match) return

  search.value = ''
  // If the receipt is outside the period being shown, jump to the month it belongs to.
  const r = periodRange.value
  if (r && !(match._day && match._day >= r.start && match._day <= r.end) && match._day) {
    selectedMonth.value = match._day.slice(0, 7)
    syncPickers('month')
    lastUnit.value = 'month'
    mode.value = 'month'
  }
  await nextTick() // let the filter watchers settle before jumping to the right page

  const idx = sortedSales.value.findIndex(s => s.SaleID === match.SaleID)
  if (idx >= 0) page.value = Math.floor(idx / pageSize.value) + 1
  highlightedSaleId.value = match.SaleID

  await nextTick()
  document.querySelector(`[data-sale-row="${match.SaleID}"]`)?.scrollIntoView({ behavior: 'smooth', block: 'center' })

  clearTimeout(highlightTimer)
  highlightTimer = setTimeout(() => { highlightedSaleId.value = null }, 3000)
}

/* ────────────────────────────────────────────────────────────
   LIFECYCLE
──────────────────────────────────────────────────────────── */
// Re-measure the pinned block when its height can change.
watch([loading, isSearching], () => nextTick(syncSticky))

onMounted(async () => {
  document.addEventListener('pointerdown', onDocPointer)
  window.addEventListener('keydown', onGlobalKey)
  nextTick(setupSticky)   // pin the cards / search / period to the very top
  await loadSales()
  applyHighlightFromQuery()
})
onUnmounted(() => {
  document.removeEventListener('pointerdown', onDocPointer)
  window.removeEventListener('keydown', onGlobalKey)
  window.removeEventListener('resize', closeSort)
  window.removeEventListener('scroll', onScrollClose, true)
  clearTimeout(highlightTimer)
  teardownSticky()
})

/* ────────────────────────────────────────────────────────────
   DELETE
──────────────────────────────────────────────────────────── */
const passwordModal = ref(false)
const adminPassword = ref('')
const showPw        = ref(false)
const deleting      = ref(false)
const deleteError   = ref('')
const successModal  = ref(false)
const deletedCount  = ref(0)

function openPasswordModal() {
  if (!selectedSales.value.length) return
  deleteError.value = ''
  passwordModal.value = true
}
function closePasswordModal() {
  if (deleting.value) return
  passwordModal.value = false
  adminPassword.value = ''
  showPw.value = false
  deleteError.value = ''
}
function closeSuccessModal() { successModal.value = false }

async function confirmDelete() {
  if (!adminPassword.value || deleting.value) return
  deleting.value = true
  deleteError.value = ''
  try {
    const count = selectedSales.value.length
    await api.post('/api/sales/bulk-delete', {
      saleIds: selectedSales.value,
      admin_password: adminPassword.value,
    })

    // Capture the count and close the password modal BEFORE clearing the
    // selection, so the modal never flashes "0 sale receipts".
    deletedCount.value = count
    passwordModal.value = false
    adminPassword.value = ''
    showPw.value = false
    deleteError.value = ''
    await nextTick()

    selectedSales.value = []
    await loadSales()
    if (page.value > totalPages.value) page.value = totalPages.value
    successModal.value = true
  } catch (err) {
    deleteError.value =
      err?.response?.data?.errors?.admin_password?.[0] ||
      err?.response?.data?.message ||
      'Incorrect password or request failed.'
  } finally {
    deleting.value = false
  }
}
</script>

<!-- Breakpoints (identical to Product List / Inventory Logs / Reports):
       ≥1500px  large screens (roomier gaps and side padding)
       ≤1100px  tablet landscape (tighter shell bleed, 2 × 2 cards)
       ≤900px   tablet / phone: only the slim toolbar is pinned, cards scroll away
       ≤700px   phone: edge-to-edge, 44px touch targets, receipt cards instead of a table,
                date picker opens as a bottom sheet
       ≤380px   very narrow phones -->
<style scoped>
/* ── TOKEN BRIDGE ── */
.sales-page {
  --sp-bg:             var(--c-bg);
  --sp-surface:        var(--c-surface);
  --sp-surface-raised: var(--c-surface-raised);
  --sp-surface-sunken: var(--c-surface-sunken);
  --sp-border:         var(--c-border);
  --sp-border-strong:  var(--c-border-strong);
  --sp-text-primary:   var(--c-text-primary);
  --sp-text-secondary: var(--c-text-secondary);
  --sp-text-muted:     var(--c-text-muted);
  --sp-text-faint:     var(--c-text-faint);
  --sp-accent:         var(--c-accent);
  --sp-accent-soft:    var(--c-accent-soft);
  --sp-accent-border:  var(--c-accent-border);
  --sp-ring:           var(--c-accent-ring);
  --sp-green:          #10b981;
  --sp-red:            #f43f5e;
  --sp-blue:           #3b82f6;
  --sp-amber:          #f59e0b;
  --sp-violet:         #6366f1;
  --radius: 16px;
  --sp-ease: cubic-bezier(.16, 1, .3, 1);

  /* ── SPACE TUNING (same top spacing as the Add / Edit / Details pages) ──
     The app shell (Layout.vue) adds its own padding around every page.
     --bleed-x / --bleed-y let this page reclaim part of that padding
     (left, right and top) on EVERY screen size; each breakpoint below sets
     its own values. --sp-pad-x is the page's own inner side padding.

     Top spacing = the shell's own 4px padding + page padding-top (16px) minus
     --bleed-y (10px) = the header starts ~10px below the top bar, so the
     "New Sale" button (taller than the title) is fully visible, not clipped.
     Raise --bleed-y to move the page up, lower it to move the page down.

     IMPORTANT: do NOT add `max-width: 100%` to .sales-page. It caps the width
     at the shell's content box, so the negative side margins below can no
     longer stretch the page and a strip is left empty. */
  --bleed-x: 30px;
  --bleed-y: 10px;
  --sp-gap: 12px;
  --sp-pad-x: 24px;

  /* Where the sticky block stops. Set automatically by the script (it
     cancels the shell's top padding so the block sits flush at the top). */
  --sticky-top: 0px;

  min-height: 100%;
  overflow-x: clip;            /* never scrolls sideways (clip keeps sticky working) */
  background: var(--sp-bg);
  padding: 16px max(var(--sp-pad-x), env(safe-area-inset-right)) 40px max(var(--sp-pad-x), env(safe-area-inset-left));
  margin: calc(-1 * var(--bleed-y)) calc(-1 * var(--bleed-x)) 0;
  font-family: 'Inter', system-ui, sans-serif;
  display: flex; flex-direction: column; gap: var(--sp-gap);
  transition: background-color .22s, padding-bottom .22s;
  -webkit-text-size-adjust: 100%;
}
.sales-page > * { min-width: 0; }
/* Extra room at the bottom so the floating bar never covers the pager / last row. */
.sales-page--has-bar { padding-bottom: 120px; }
.sr-only { position: absolute; width: 1px; height: 1px; overflow: hidden; clip: rect(0 0 0 0); white-space: nowrap; }

/* Snappier taps on touch screens */
.sales-page button, .sales-page a { touch-action: manipulation; -webkit-tap-highlight-color: transparent; }

/* PAGE HEADER
   One compact row: "SALES / Transaction" on the left, New Sale on the right.
   "Sales" and "Transaction" share the same size (16px), each keeping its own style. */
.page-header { display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap; }
.page-heading { min-width: 0; display: flex; flex-direction: column; gap: 2px; }
.page-title-row { display: flex; align-items: baseline; flex-wrap: wrap; gap: 4px 10px; min-width: 0; }
.page-eyebrow { font-size: 16px; font-weight: 700; letter-spacing: .12em; color: var(--sp-accent); text-transform: uppercase; line-height: 1.2; margin: 0; }
.page-crumb-sep { font-size: 16px; font-weight: 300; color: var(--sp-text-faint); line-height: 1.2; }
.page-title   { font-size: 16px; font-weight: 800; color: var(--sp-text-primary); letter-spacing: -.02em; line-height: 1.2; margin: 0; transition: color .22s; }
.header-actions { display: flex; gap: 10px; align-items: center; flex-wrap: wrap; }

/* BUTTONS */
.btn {
  display: inline-flex; align-items: center; justify-content: center; gap: 7px;
  font-size: 13px; font-weight: 600; font-family: inherit;
  border-radius: 10px; padding: 10px 18px; cursor: pointer;
  border: 1.5px solid transparent; text-decoration: none;
  transition: background .18s, border-color .18s, color .18s, box-shadow .18s, transform .15s;
}
.btn:active { transform: scale(.98); }
.btn:focus-visible { outline: 2px solid var(--sp-accent); outline-offset: 2px; }
.btn--sm { padding: 7px 14px; font-size: 12.5px; }
.btn--primary { background: linear-gradient(135deg, var(--sp-accent), var(--c-accent-deep)); color: #fff; box-shadow: var(--c-shadow-accent); }
.btn--primary:hover { filter: brightness(1.08); box-shadow: var(--c-shadow-accent-h); transform: translateY(-1px); }
.btn--ghost { background: var(--sp-surface); border-color: var(--sp-border-strong); color: var(--sp-text-secondary); }
.btn--ghost:hover { border-color: var(--sp-accent-border); color: var(--sp-accent); }
.btn--danger { background: rgba(244,63,94,.10); border-color: rgba(244,63,94,.30); color: var(--sp-red); }
.btn--danger:hover { background: rgba(244,63,94,.16); border-color: rgba(244,63,94,.45); }
html[data-theme="dark"] .btn--danger { background: rgba(244,63,94,.14); color: #F87171; border-color: rgba(244,63,94,.35); }
html[data-theme="dark"] .btn--danger:hover { background: rgba(244,63,94,.20); }
.selected-count { background: var(--sp-red); color: #fff; font-size: 11px; font-weight: 700; border-radius: 20px; padding: 1px 7px; margin-left: 2px; }

/* ── STICKY BLOCK ── */
.sticky-controls { display: flex; flex-direction: column; gap: 10px; min-width: 0; }

/* SUMMARY CARDS (same compact style as the Product List cards) */
.kpi-strip { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 10px; }
.kpi-card {
  display: flex; align-items: center; gap: 10px; text-align: left; min-width: 0;
  padding: 8px 12px; font-family: inherit;
  background: var(--sp-surface); border: 1px solid var(--sp-border);
  border-radius: 14px; box-shadow: var(--c-shadow-sm);
  transition: border-color .18s, background-color .22s, box-shadow .18s;
  animation: kpi-rise .6s var(--sp-ease) backwards;
}
.kpi-card:nth-child(2) { animation-delay: 60ms; }
.kpi-card:nth-child(3) { animation-delay: 120ms; }
.kpi-card:nth-child(4) { animation-delay: 180ms; }
@keyframes kpi-rise { from { opacity: 0; transform: translateY(12px); } to { opacity: 1; transform: translateY(0); } }
/* first card gets the soft accent tint (same as the first Product List card) */
.kpi-card--featured { background: var(--sp-accent-soft); border-color: var(--sp-accent-border); }
.kpi-card--search { border-color: rgba(245,158,11,.35); background: rgba(245,158,11,.07); }
.kpi-icon {
  width: 34px; height: 34px; border-radius: 10px; flex-shrink: 0;
  display: flex; align-items: center; justify-content: center; font-size: 14px;
}
.kpi-icon--accent { background: var(--sp-accent-soft); color: var(--sp-accent); }
.kpi-icon--green  { background: rgba(16,185,129,.14); color: var(--sp-green); }
.kpi-icon--blue   { background: rgba(59,130,246,.14); color: var(--sp-blue); }
.kpi-icon--amber  { background: rgba(245,158,11,.16); color: var(--sp-amber); }
.kpi-icon--violet { background: rgba(99,102,241,.14); color: var(--sp-violet); }
.kpi-body  { display: flex; flex-direction: column; gap: 2px; min-width: 0; }
.kpi-label { font-size: 10.5px; font-weight: 700; letter-spacing: .05em; text-transform: uppercase; color: var(--sp-text-muted); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.kpi-value {
  font-size: 20px; font-weight: 800; letter-spacing: -.03em; line-height: 1.1;
  color: var(--sp-text-primary); font-variant-numeric: tabular-nums;
  white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
}
.kpi-value--text { font-size: 17px; letter-spacing: -.02em; }
.kpi-hint { font-size: 11.5px; font-weight: 600; color: var(--sp-text-faint); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; font-variant-numeric: tabular-nums; }

/* TOOLBAR: search + period in one card */
.toolbar {
  display: flex; align-items: center; gap: 10px; flex-wrap: wrap;
  background: var(--sp-surface); border: 1px solid var(--sp-border);
  border-radius: var(--radius); padding: 8px 10px;
  box-shadow: var(--c-shadow-sm);
}
.search-field { position: relative; flex: 1 1 260px; min-width: 0; display: flex; align-items: center; }
.search-icon { position: absolute; left: 13px; font-size: 12px; color: var(--sp-text-faint); pointer-events: none; }
.search-input {
  width: 100%; height: 38px; padding: 0 40px 0 36px;
  border: 1.5px solid var(--sp-border-strong); border-radius: 10px;
  background: var(--sp-surface-raised); color: var(--sp-text-primary);
  font-size: 13.5px; font-family: inherit; outline: none;
  transition: border-color .18s, box-shadow .18s, background-color .22s, color .22s;
  -webkit-appearance: none; appearance: none;
}
.search-input::-webkit-search-cancel-button { display: none; }
.search-input:focus { border-color: var(--sp-accent); box-shadow: 0 0 0 3px var(--sp-ring); }
.search-input::placeholder { color: var(--sp-text-faint); }
.search-clear {
  position: absolute; right: 8px; width: 24px; height: 24px; border: none; border-radius: 6px;
  background: none; color: var(--sp-text-faint); cursor: pointer; font-size: 11px;
  display: flex; align-items: center; justify-content: center; transition: background .15s, color .15s;
}
.search-clear:hover { background: var(--sp-border); color: var(--sp-text-primary); }
.search-kbd {
  position: absolute; right: 10px; min-width: 22px; height: 22px; padding: 0 6px;
  display: flex; align-items: center; justify-content: center;
  font: 600 11px 'Inter', system-ui, sans-serif; color: var(--sp-text-faint);
  border: 1px solid var(--sp-border-strong); border-radius: 6px; pointer-events: none;
}
.search-note {
  display: flex; align-items: center; gap: 8px; flex-wrap: wrap; margin: 0;
  padding: 8px 14px; border-radius: 10px;
  font-size: 12.5px; color: var(--sp-text-secondary);
  background: var(--sp-accent-soft); border: 1px solid var(--sp-accent-border);
}
.search-note i { color: var(--sp-accent); }
.search-note strong { color: var(--sp-text-primary); }
.link-btn { background: none; border: none; padding: 0; margin-left: auto; font: inherit; font-weight: 600; color: var(--sp-accent); cursor: pointer; }
.link-btn:hover { text-decoration: underline; }

/* ── PERIOD CONTROLS (same look as the Reports period bar) ── */
.period-group { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; transition: opacity .18s; }
.period-group--muted { opacity: .55; }
.period-nav { display: flex; align-items: center; gap: 6px; }

.seg {
  display: inline-flex; gap: 2px; padding: 3px; height: 38px;
  background: var(--sp-surface-sunken);
  border: 1px solid var(--sp-border);
  border-radius: 11px;
}
.seg-btn {
  display: inline-flex; align-items: center; justify-content: center;
  border: none; background: transparent; cursor: pointer;
  font-family: inherit; font-size: 12.5px; font-weight: 600;
  color: var(--sp-text-muted);
  padding: 0 14px; border-radius: 8px; white-space: nowrap;
  transition: background-color .16s ease, color .16s ease;
}
.seg-btn:hover:not(.seg-btn--active):not(:disabled) { color: var(--sp-text-primary); }
.seg-btn--active { background: var(--sp-accent); color: #fff; }
.seg-btn:disabled { opacity: .4; cursor: not-allowed; }
.seg--sm { height: auto; }
.seg--sm .seg-btn { padding: 5px 12px; font-size: 12px; }

.icon-btn {
  width: 38px; height: 38px; border-radius: 10px; cursor: pointer; flex-shrink: 0;
  display: inline-flex; align-items: center; justify-content: center;
  border: 1px solid var(--sp-border-strong);
  background: var(--sp-surface-sunken);
  color: var(--sp-text-secondary);
  font-size: 12px;
  transition: background-color .16s ease, border-color .16s ease, color .16s ease;
}
.icon-btn:hover:not(:disabled) { border-color: var(--sp-accent-border); color: var(--sp-text-primary); background: var(--sp-surface-raised); }
.icon-btn:disabled { opacity: .4; cursor: not-allowed; }

/* ── CALENDAR PICKER ── */
.picker { position: relative; }
.picker-backdrop { display: none; }
.pk-grab { display: none; }
.picker-trigger {
  display: inline-flex; align-items: center; gap: 10px;
  height: 38px; min-width: 200px; padding: 0 12px 0 13px;
  border: 1.5px solid var(--sp-border-strong);
  background: var(--sp-surface);
  border-radius: 11px;
  font-family: inherit; font-size: 13.5px; font-weight: 700;
  color: var(--sp-text-primary);
  cursor: pointer;
  transition: border-color .15s ease, box-shadow .15s ease, background-color .15s ease;
}
.picker-trigger > span { flex: 1; text-align: left; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; min-width: 0; }
.picker-ico { font-size: 13px; color: var(--sp-accent); }
.picker-caret { font-size: 10px; color: var(--sp-text-muted); transition: transform .22s var(--sp-ease); }
.picker-trigger:hover { border-color: var(--sp-accent-border); background: var(--sp-surface-raised); }
.picker-trigger:focus-visible { outline: 2px solid var(--sp-accent); outline-offset: 2px; }
.picker-trigger--open { border-color: var(--sp-accent); box-shadow: 0 0 0 3px var(--sp-accent-soft); }
.picker-trigger--open .picker-caret { transform: rotate(180deg); }

/* Compact dropdown: never taller than the screen (scrolls inside itself as a last resort). */
.picker-pop {
  position: absolute; top: calc(100% + 6px); left: 0; z-index: 40;
  width: 272px; max-width: calc(100vw - 32px);
  max-height: calc(100vh - 120px); overflow-y: auto; overscroll-behavior: contain;
  padding: 10px;
  background: var(--sp-surface);
  border: 1px solid var(--sp-border-strong);
  border-radius: 16px;
  box-shadow: 0 24px 48px -18px rgba(0,0,0,.5), 0 4px 14px rgba(0,0,0,.14);
  transform-origin: top left;
  scrollbar-width: thin;
}
/* On wide screens the picker sits at the right end of the toolbar: open it leftwards. */
@media (min-width: 1001px) {
  .picker-pop { left: auto; right: 0; transform-origin: top right; }
}
.pop-enter-active, .pop-leave-active { transition: opacity .16s ease, transform .2s var(--sp-ease); }
.pop-enter-from, .pop-leave-to { opacity: 0; transform: translateY(-6px) scale(.97); }

/* One / Range switch inside the dropdown: full width, equal halves */
.pk-span { display: flex; width: 100%; margin-bottom: 8px; }
.pk-span .seg-btn { flex: 1; text-align: center; padding: 5px 6px; font-size: 12px; }

/* Range picker: From → To boxes + hint */
.pk-range { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 6px; margin-bottom: 6px; }
.pk-range-box {
  min-width: 0; padding: 5px 9px;
  border: 1px solid var(--sp-border); border-radius: 9px;
  background: var(--sp-surface-sunken);
  transition: border-color .15s ease, box-shadow .15s ease;
}
.pk-range-box span { display: block; font-size: 9.5px; font-weight: 700; letter-spacing: .05em; text-transform: uppercase; color: var(--sp-text-faint); }
.pk-range-box strong { display: block; margin-top: 1px; font-size: 12.5px; font-weight: 700; color: var(--sp-text-primary); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.pk-range-box--active { border-color: var(--sp-accent); box-shadow: 0 0 0 3px var(--sp-accent-soft); }
.pk-hint { margin: 0 0 8px; font-size: 11.5px; line-height: 1.35; font-weight: 600; color: var(--sp-text-muted); }

.pk-head { display: flex; align-items: center; justify-content: space-between; gap: 6px; margin-bottom: 8px; }
.pk-nav {
  width: 28px; height: 28px; flex-shrink: 0; border-radius: 9px; cursor: pointer;
  display: inline-flex; align-items: center; justify-content: center;
  border: 1px solid transparent; background: var(--sp-surface-sunken);
  color: var(--sp-text-secondary); font-size: 10.5px;
  transition: background-color .15s ease, color .15s ease, border-color .15s ease;
}
.pk-nav:hover:not(:disabled) { background: var(--sp-accent-soft); color: var(--sp-accent); border-color: var(--sp-accent-border); }
.pk-nav:disabled { opacity: .35; cursor: not-allowed; }
.pk-nav--hide { visibility: hidden; }
.pk-title {
  flex: 1; display: inline-flex; align-items: center; justify-content: center; gap: 7px;
  height: 28px; border: none; border-radius: 9px; background: transparent; cursor: pointer;
  font: inherit; font-size: 13.5px; font-weight: 800; letter-spacing: -.01em;
  color: var(--sp-text-primary);
  transition: background-color .15s ease;
}
.pk-title i { font-size: 9px; color: var(--sp-text-muted); }
.pk-title:hover:not(:disabled) { background: var(--sp-surface-raised); }
.pk-title:disabled { cursor: default; }

.pk-days { display: grid; grid-template-columns: repeat(7, minmax(0, 1fr)); gap: 2px; }
.pk-dow { text-align: center; padding: 2px 0 4px; font-size: 10px; font-weight: 700; letter-spacing: .04em; text-transform: uppercase; color: var(--sp-text-faint); }
.pk-blank { display: block; }
.pk-day {
  position: relative; height: 31px; min-width: 0; padding: 0;
  border: 1px solid transparent; border-radius: 9px; background: transparent; cursor: pointer;
  font: inherit; font-size: 12.5px; font-weight: 600; font-variant-numeric: tabular-nums;
  color: var(--sp-text-primary);
  transition: background-color .14s ease, color .14s ease, border-color .14s ease, transform .14s var(--sp-ease);
}

.pk-grid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 5px; }
.pk-cell {
  position: relative; height: 38px; padding: 0;
  border: 1px solid transparent; border-radius: 10px; background: transparent; cursor: pointer;
  font: inherit; font-size: 13px; font-weight: 700; font-variant-numeric: tabular-nums;
  color: var(--sp-text-primary);
  transition: background-color .14s ease, color .14s ease, border-color .14s ease, transform .14s var(--sp-ease);
}

.pk-day:hover:not(:disabled):not(.pk-on),
.pk-cell:hover:not(:disabled):not(.pk-on) { background: var(--sp-accent-soft); color: var(--sp-accent); transform: scale(1.05); }
.pk-day:focus-visible, .pk-cell:focus-visible, .pk-nav:focus-visible, .pk-title:focus-visible,
.pk-link:focus-visible, .seg-btn:focus-visible, .icon-btn:focus-visible { outline: 2px solid var(--sp-accent); outline-offset: 2px; }
.pk-day:disabled, .pk-cell:disabled { opacity: .28; cursor: not-allowed; }
.pk-today { border-color: var(--sp-accent-border); color: var(--sp-accent); }
.pk-today::after {
  content: ''; position: absolute; bottom: 3px; left: 50%; width: 4px; height: 4px; margin-left: -2px;
  border-radius: 50%; background: var(--sp-accent);
}
.pk-on { background: var(--sp-accent); border-color: var(--sp-accent); color: #fff; box-shadow: 0 6px 14px -6px var(--sp-accent); }
.pk-on::after { background: #fff; }
/* Range band: soft fill between the two end days / months / years */
.pk-mid { background: var(--sp-accent-soft); border-radius: 6px; color: var(--sp-text-primary); }
.pk-edge-s { border-top-right-radius: 4px; border-bottom-right-radius: 4px; }
.pk-edge-e { border-top-left-radius: 4px; border-bottom-left-radius: 4px; }

.pk-foot { display: flex; align-items: center; justify-content: space-between; gap: 8px; margin-top: 8px; padding-top: 6px; border-top: 1px solid var(--sp-border); }
.pk-foot-end { display: inline-flex; align-items: center; gap: 2px; }
.pk-link {
  display: inline-flex; align-items: center; gap: 6px; border: none; background: transparent; cursor: pointer;
  font: inherit; font-size: 12px; font-weight: 700; color: var(--sp-accent);
  padding: 4px 8px; border-radius: 8px;
  transition: background-color .15s ease;
}
.pk-link i { font-size: 11px; }
.pk-link:hover:not(:disabled) { background: var(--sp-accent-soft); }
.pk-link:disabled { opacity: .4; cursor: default; }
.pk-link--muted { color: var(--sp-text-muted); }
.pk-link--muted:hover:not(:disabled) { background: var(--sp-surface-raised); color: var(--sp-text-primary); }

/* TABLE CARD */
.table-card {
  background: var(--sp-surface); border: 1px solid var(--sp-border); border-radius: var(--radius);
  box-shadow: var(--c-shadow-sm); overflow: hidden;
  transition: background-color .22s, border-color .22s;
  scroll-margin-top: 120px;   /* the pager sets a precise value in JS */
}
.table-wrap { overflow-x: auto; -webkit-overflow-scrolling: touch; }
.data-table { width: 100%; border-collapse: collapse; font-size: 13.5px; }
.data-table thead th {
  background: var(--sp-surface-raised); color: var(--sp-text-faint);
  font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: .07em;
  text-align: left; padding: 12px 16px; border-bottom: 1px solid var(--sp-border);
  white-space: nowrap; transition: background-color .22s, color .22s, border-color .22s;
}
.th-right { text-align: right !important; }
.th-checkbox { width: 44px; }
.th-go { width: 36px; padding-left: 0 !important; text-align: right; }

.sort-btn {
  display: inline-flex; align-items: center; gap: 6px; padding: 0; background: none; border: none;
  font: inherit; text-transform: inherit; letter-spacing: inherit; color: inherit; cursor: pointer; transition: color .15s;
}
.sort-btn--right { flex-direction: row-reverse; }
.sort-btn:hover { color: var(--sp-text-primary); }
.sort-btn:focus-visible { outline: 2px solid var(--sp-accent); outline-offset: 3px; border-radius: 4px; }
.sort-icon { font-size: 10px; opacity: .5; }
.sort-icon--on { opacity: 1; color: var(--sp-accent); }

.data-table tbody tr { transition: background-color .15s; }
.data-table tbody tr:hover td { background: var(--sp-surface-raised); }
.data-table tbody tr.row--selected td { background: var(--sp-accent-soft); }
.data-table tbody td { padding: 14px 16px; border-bottom: 1px solid var(--sp-border); white-space: nowrap; transition: background-color .15s, border-color .22s; }
.data-table tbody tr:last-child td { border-bottom: none; }
.row-click { cursor: pointer; }
.row-go { font-size: 11px; color: var(--sp-text-faint); transition: color .15s, transform .15s; }
.row-click:hover .row-go { color: var(--sp-accent); transform: translateX(2px); }

/* ROW HIGHLIGHT (arriving from a notification) */
.row-highlight td { background: var(--sp-accent-soft) !important; animation: sale-row-pulse 1.6s ease-in-out 1; }
@keyframes sale-row-pulse {
  0%   { background: var(--sp-accent-soft); }
  50%  { background: rgba(16,185,129,.18); }
  100% { background: var(--sp-accent-soft); }
}
html[data-theme="dark"] .row-highlight td { background: rgba(16,185,129,.14) !important; }

/* SEARCH MATCH */
.data-table mark {
  background: var(--sp-accent-soft); color: var(--sp-accent);
  border-radius: 3px; padding: 0 2px; font-weight: 700;
}

/* CHECKBOX (same size and shape as the Product List checkboxes: 20px, 6px corners) */
.checkbox-wrap { position: relative; display: inline-flex; cursor: pointer; }
.checkbox-wrap input { position: absolute; opacity: 0; width: 20px; height: 20px; cursor: pointer; margin: 0; }
.checkbox-box {
  width: 20px; height: 20px; border-radius: 6px;
  border: 1.5px solid var(--sp-border-strong); background: var(--sp-surface);
  display: flex; align-items: center; justify-content: center;
  font-size: 10px; color: transparent;
  transition: background-color .15s, border-color .15s, color .15s, box-shadow .15s;
}
.checkbox-wrap:hover .checkbox-box { border-color: var(--sp-accent); }
.checkbox-wrap input:checked + .checkbox-box,
.checkbox-wrap--partial .checkbox-box { background: var(--sp-accent); border-color: var(--sp-accent); color: #fff; }
.checkbox-wrap input:focus-visible + .checkbox-box { box-shadow: 0 0 0 3px var(--sp-ring); }

/* CELLS */
.cell-muted     { color: var(--sp-text-muted); }
.cell-secondary { color: var(--sp-text-secondary); }
.cell-amount    { font-weight: 700; color: var(--sp-text-primary); text-align: right; font-variant-numeric: tabular-nums; }
.receipt-link { font-weight: 700; color: var(--sp-accent); text-decoration: none; font-variant-numeric: tabular-nums; }
.receipt-link:hover { text-decoration: underline; }
.receipt-link:focus-visible { outline: 2px solid var(--sp-accent); outline-offset: 2px; border-radius: 3px; }

.status-pill { display: inline-flex; font-size: 11px; font-weight: 700; border-radius: 20px; padding: 4px 11px; letter-spacing: .03em; }
.status-pill--paid { background: rgba(16,185,129,.12); color: var(--sp-green); }
.status-pill--void { background: rgba(244,63,94,.12);  color: var(--sp-red); }
html[data-theme="dark"] .status-pill--paid { background: rgba(16,185,129,.18); color: #4ADE80; }
html[data-theme="dark"] .status-pill--void { background: rgba(244,63,94,.18);  color: #F87171; }

/* PHONE-ONLY TOOLS (select all + sort) */
.mobile-tools { display: none; }

/* EMPTY / LOADING / ERROR */
.td-empty { padding: 56px 24px !important; text-align: center; border-bottom: none !important; }
.empty-state { display: flex; flex-direction: column; align-items: center; gap: 8px; color: var(--sp-text-faint); white-space: normal; }
.empty-state i { font-size: 36px; margin-bottom: 4px; }
.empty-state p { font-size: 14.5px; font-weight: 700; color: var(--sp-text-secondary); margin: 0; }
.empty-state span { font-size: 12.5px; color: var(--sp-text-muted); max-width: 360px; line-height: 1.5; }
.empty-state .btn { margin-top: 8px; }

.state-block { padding: 18px 20px; display: flex; flex-direction: column; gap: 12px; }
.state-block--center { align-items: center; padding: 56px 20px; text-align: center; }
.state-icon { font-size: 30px; }
.state-icon--error { color: var(--sp-red); }
.state-title { margin: 0; font-size: 14px; color: var(--sp-text-muted); max-width: 420px; line-height: 1.5; }
.skel-row {
  height: 40px; border-radius: 8px;
  background: linear-gradient(90deg, var(--sp-surface-raised) 25%, var(--sp-border) 50%, var(--sp-surface-raised) 75%);
  background-size: 200% 100%; animation: skel-shimmer 1.4s linear infinite;
}
@keyframes skel-shimmer { to { background-position: -200% 0; } }

/* TABLE FOOTER + PAGINATION (same as Product List) */
.table-footer {
  padding: 11px 18px; border-top: 1px solid var(--sp-border);
  font-size: 12px; color: var(--sp-text-muted); background: var(--sp-surface-raised);
}
.table-footer strong { color: var(--sp-text-primary); }
.table-footer--pager { display: flex; align-items: center; justify-content: space-between; gap: 10px 16px; flex-wrap: wrap; }
.footer-controls { display: flex; align-items: center; gap: 10px 16px; flex-wrap: wrap; }

.pager-size { display: inline-flex; align-items: center; gap: 8px; font-size: 12px; font-weight: 600; color: var(--sp-text-muted); }
.pager-size select {
  height: 32px; padding: 0 8px; border: 1.5px solid var(--sp-border-strong); border-radius: 8px;
  background: var(--sp-surface); color: var(--sp-text-secondary); font: inherit; font-size: 12.5px; font-weight: 600; cursor: pointer;
}
.pager { display: flex; align-items: center; flex-wrap: wrap; gap: 4px; }
.pager-btn {
  min-width: 32px; height: 32px; padding: 0 9px; border-radius: 8px; cursor: pointer;
  display: inline-flex; align-items: center; justify-content: center; gap: 6px;
  border: 1.5px solid var(--sp-border-strong); background: var(--sp-surface);
  color: var(--sp-text-secondary); font-family: inherit; font-size: 12.5px; font-weight: 600;
  font-variant-numeric: tabular-nums;
  transition: background-color .15s, border-color .15s, color .15s;
}
.pager-btn i { font-size: 10px; }
.pager-btn--wide { padding: 0 12px; }
.pager-btn:hover:not(:disabled):not(.pager-btn--on) { border-color: var(--sp-accent-border); color: var(--sp-accent); background: var(--sp-accent-soft); }
.pager-btn:focus-visible, .pager-size select:focus-visible { outline: none; box-shadow: 0 0 0 3px var(--sp-ring); }
.pager-btn:disabled { opacity: .4; cursor: not-allowed; }
.pager-btn--on { background: var(--sp-accent); border-color: var(--sp-accent); color: #fff; cursor: default; }
.pager-gap { min-width: 20px; text-align: center; color: var(--sp-text-faint); font-weight: 700; }

/* ── SORT DROPDOWN (phones): compact custom menu, replaces the native <select> list ── */
.menu-backdrop { position: fixed; inset: 0; z-index: 1000; background: transparent; }
.sort-menu {
  position: fixed; display: flex; flex-direction: column; overflow-y: auto;
  padding: 6px; border-radius: 14px;
  background: var(--sp-surface); border: 1px solid var(--sp-border-strong);
  box-shadow: 0 18px 44px rgba(0,0,0,.45), 0 2px 6px rgba(0,0,0,.2);
  transform-origin: top right; overscroll-behavior: contain;
}
.sort-menu--up { transform-origin: bottom right; }
.sort-menu-title {
  margin: 4px 10px 6px; font-size: 10.5px; font-weight: 700;
  letter-spacing: .08em; text-transform: uppercase; color: var(--sp-text-faint);
}
.sort-opt {
  position: relative; display: flex; align-items: center; gap: 10px;
  width: 100%; min-height: 40px; padding: 0 10px;
  border: none; border-radius: 9px; background: transparent;
  color: var(--sp-text-secondary); font: inherit; font-size: 13px; font-weight: 600;
  text-align: left; cursor: pointer;
  transition: background-color .12s ease, color .12s ease;
}
/* thin divider between each pair (date / amount / customer) */
.sort-opt--sep { margin-top: 5px; }
.sort-opt--sep::before {
  content: ''; position: absolute; left: 10px; right: 10px; top: -3px;
  height: 1px; background: var(--sp-border);
}
.sort-opt-icon { width: 14px; text-align: center; font-size: 12px; color: var(--sp-text-faint); flex-shrink: 0; }
.sort-opt:active, .sort-opt:focus-visible { background: var(--sp-surface-raised); outline: none; }
.sort-opt--on { background: var(--sp-accent-soft); color: var(--sp-accent); }
.sort-opt--on .sort-opt-icon { color: var(--sp-accent); }
.sort-opt-check { margin-left: auto; font-size: 12px; }

/* pop in from the Sort button */
.menu-enter-active, .menu-leave-active { transition: opacity .16s ease; }
.menu-enter-from, .menu-leave-to { opacity: 0; }
.menu-enter-active .sort-menu, .menu-leave-active .sort-menu { transition: transform .18s var(--sp-ease); }
.menu-enter-from .sort-menu, .menu-leave-to .sort-menu { transform: scale(.95) translateY(-6px); }
.menu-enter-from .sort-menu--up, .menu-leave-to .sort-menu--up { transform: scale(.95) translateY(6px); }

/* The Sort button only exists on phones; never show the menu on wider screens */
@media (min-width: 701px) { .menu-backdrop { display: none; } }

/* BACK TO TOP: floating arrow, phones and tablets only */
.back-top { display: none; }

/* FLOATING SELECTION BAR
   Rendered through <Teleport to="body">, so it can't see the .sales-page
   token bridge; it uses the global --c-* tokens (with fallbacks) instead. */
.float-bar {
  position: fixed; left: 50%; bottom: 24px; transform: translateX(-50%);
  z-index: 900;
  display: flex; align-items: center; gap: 18px;
  max-width: calc(100vw - 24px);
  padding: 10px 10px 10px 18px;
  background: var(--c-surface, #FFFFFF);
  border: 1px solid var(--c-border-strong, #E5E7EB);
  border-radius: 16px;
  box-shadow: 0 14px 40px rgba(15, 23, 42, .26), 0 2px 8px rgba(15, 23, 42, .10);
  font-family: 'Inter', system-ui, sans-serif;
}
html[data-theme="dark"] .float-bar {
  background: var(--c-surface, #1E2130);
  border-color: var(--c-border-strong, #2A2D3E);
  box-shadow: 0 14px 40px rgba(0, 0, 0, .6), 0 2px 8px rgba(0, 0, 0, .35);
}
.float-bar-count {
  display: inline-flex; align-items: center; gap: 9px;
  font-size: 13px; font-weight: 600; color: var(--c-text-secondary, #475569);
  white-space: nowrap;
}
.float-bar-badge {
  min-width: 26px; height: 26px; padding: 0 8px; border-radius: 999px;
  display: inline-flex; align-items: center; justify-content: center;
  background: rgba(244, 63, 94, .12); color: #f43f5e;
  font-size: 12.5px; font-weight: 800; font-variant-numeric: tabular-nums;
}
html[data-theme="dark"] .float-bar-badge { background: rgba(244, 63, 94, .18); color: #F87171; }
.float-bar-actions { display: flex; align-items: center; gap: 8px; }
.float-btn {
  height: 38px; padding: 0 16px;
  display: inline-flex; align-items: center; justify-content: center; gap: 7px;
  font: 700 13px 'Inter', system-ui, sans-serif;
  border-radius: 10px; cursor: pointer; white-space: nowrap;
  transition: background-color .15s, border-color .15s, color .15s, filter .15s, transform .12s, box-shadow .15s;
}
.float-btn:active { transform: scale(.97); }
.float-btn:focus-visible { outline: 2px solid #f43f5e; outline-offset: 2px; }
.float-btn--cancel {
  background: var(--c-surface-raised, #F3F4F6);
  border: 1.5px solid var(--c-border-strong, #E5E7EB);
  color: var(--c-text-secondary, #475569);
}
.float-btn--cancel:hover { background: var(--c-border, #E5E7EB); color: var(--c-text-primary, #0F172A); }
.float-btn--delete {
  background: linear-gradient(135deg, #f43f5e, #e11d48);
  border: none; color: #fff;
  box-shadow: 0 2px 12px rgba(244, 63, 94, .35);
}
.float-btn--delete:hover { filter: brightness(1.08); box-shadow: 0 4px 20px rgba(244, 63, 94, .5); transform: translateY(-1px); }

.float-bar-enter-active { transition: opacity .22s ease, transform .22s cubic-bezier(.34, 1.3, .64, 1); }
.float-bar-leave-active { transition: opacity .16s ease, transform .16s ease; }
.float-bar-enter-from, .float-bar-leave-to { opacity: 0; transform: translate(-50%, 22px); }

/* SUCCESS CONFIRMATION MODAL */
.success-modal {
  width: 100%; max-width: 420px;
  background: #FFFFFF; border: 1px solid #E5E7EB;
  border-radius: 22px; box-shadow: 0 24px 64px rgba(0,0,0,.35); overflow: hidden;
  display: flex; flex-direction: column;
}
html[data-theme="dark"] .success-modal { background: #1E2130; border-color: #2A2D3E; box-shadow: 0 24px 64px rgba(0,0,0,.6); }
.success-modal::before { content: ''; display: block; height: 4px; background: linear-gradient(90deg, #10b981, #34d399); }
.success-modal-icon-ring { display: flex; align-items: center; justify-content: center; padding: 28px 0 0; }
.success-modal-icon {
  width: 64px; height: 64px; border-radius: 50%;
  background: rgba(16,185,129,.12); border: 2px solid rgba(16,185,129,.30);
  display: flex; align-items: center; justify-content: center;
  font-size: 26px; color: #10b981; box-shadow: 0 0 0 10px rgba(16,185,129,.06);
  animation: success-pop .4s cubic-bezier(.34,1.56,.64,1) both;
}
html[data-theme="dark"] .success-modal-icon { background: rgba(16,185,129,.16); color: #4ADE80; box-shadow: 0 0 0 10px rgba(16,185,129,.08); }
@keyframes success-pop { from { transform: scale(.5); opacity: 0; } to { transform: scale(1); opacity: 1; } }
.success-modal-body { padding: 18px 26px 22px; display: flex; flex-direction: column; align-items: center; gap: 10px; text-align: center; }
.success-modal-title { font-size: 18px; font-weight: 800; color: var(--sp-text-primary); letter-spacing: -.02em; margin: 0; }
.success-modal-desc { font-size: 13px; line-height: 1.65; color: var(--sp-text-muted); margin: 0; }
.success-modal-desc strong { color: var(--sp-text-primary); }
.success-summary-chip {
  display: flex; align-items: center; gap: 12px; width: 100%;
  background: rgba(16,185,129,.08); border: 1px solid rgba(16,185,129,.20);
  border-radius: 12px; padding: 12px 14px; margin-top: 6px; text-align: left;
}
html[data-theme="dark"] .success-summary-chip { background: rgba(16,185,129,.10); border-color: rgba(16,185,129,.25); }
.success-summary-icon {
  width: 36px; height: 36px; border-radius: 9px; flex-shrink: 0;
  background: rgba(16,185,129,.15); color: #10b981;
  display: flex; align-items: center; justify-content: center; font-size: 14px;
}
html[data-theme="dark"] .success-summary-icon { color: #4ADE80; background: rgba(16,185,129,.20); }
.success-summary-info { flex: 1; min-width: 0; }
.success-summary-label { font-size: 12px; font-weight: 600; color: #10b981; margin: 0 0 2px; }
html[data-theme="dark"] .success-summary-label { color: #4ADE80; }
.success-summary-val { font-size: 13.5px; font-weight: 700; color: var(--sp-text-primary); margin: 0; }
.success-summary-badge {
  display: inline-flex; align-items: center; font-size: 11px; font-weight: 700;
  background: rgba(16,185,129,.15); color: #10b981; border-radius: 20px; padding: 3px 10px; flex-shrink: 0;
}
html[data-theme="dark"] .success-summary-badge { background: rgba(16,185,129,.22); color: #4ADE80; }
.success-modal-footer { padding: 0 26px 26px; }
.success-modal-btn {
  width: 100%; height: 44px; display: inline-flex; align-items: center; justify-content: center; gap: 8px;
  font-size: 14px; font-weight: 700; font-family: 'Inter', system-ui, sans-serif;
  border-radius: 11px; cursor: pointer; border: none;
  background: linear-gradient(135deg, #10b981, #059669); color: #fff; box-shadow: 0 2px 12px rgba(16,185,129,.30);
  transition: filter .18s, transform .15s, box-shadow .18s;
}
.success-modal-btn:hover { filter: brightness(1.08); transform: translateY(-1px); box-shadow: 0 4px 20px rgba(16,185,129,.40); }
.success-modal-btn:active { transform: scale(.97); }

/* MODALS */
.modal-backdrop {
  position: fixed; inset: 0; z-index: 10000;
  background: rgba(15, 23, 42, .70);
  display: flex; align-items: center; justify-content: center; padding: 20px;
}
html[data-theme="dark"] .modal-backdrop { background: rgba(0, 0, 0, .82); }
.modal-fade-enter-active { transition: opacity .22s ease, transform .22s ease; }
.modal-fade-leave-active { transition: opacity .18s ease, transform .18s ease; }
.modal-fade-enter-from, .modal-fade-leave-to { opacity: 0; transform: scale(.95) translateY(10px); }

.del-modal {
  width: 100%; max-width: 420px;
  background: #FFFFFF; border: 1px solid #E5E7EB;
  border-radius: 22px; box-shadow: 0 24px 64px rgba(0,0,0,.35); overflow: hidden;
  display: flex; flex-direction: column;
}
html[data-theme="dark"] .del-modal { background: #1E2130; border-color: #2A2D3E; box-shadow: 0 24px 64px rgba(0,0,0,.6); }
.del-modal::before { content: ''; display: block; height: 4px; background: linear-gradient(90deg, #f43f5e, #fb7185); }
.del-modal-icon-ring { display: flex; align-items: center; justify-content: center; padding: 28px 0 0; }
.del-modal-icon {
  width: 60px; height: 60px; border-radius: 16px;
  background: rgba(244,63,94,.10); border: 1.5px solid rgba(244,63,94,.25);
  display: flex; align-items: center; justify-content: center;
  font-size: 22px; color: #f43f5e; box-shadow: 0 0 0 8px rgba(244,63,94,.06);
}
html[data-theme="dark"] .del-modal-icon { background: rgba(244,63,94,.14); color: #F87171; box-shadow: 0 0 0 8px rgba(244,63,94,.08); }
.del-modal-body { padding: 18px 26px 22px; display: flex; flex-direction: column; align-items: center; gap: 10px; text-align: center; }
.del-modal-title { font-size: 18px; font-weight: 800; color: var(--sp-text-primary); letter-spacing: -.02em; margin: 0; }
.del-modal-desc  { font-size: 13px; line-height: 1.65; color: var(--sp-text-muted); margin: 0; }
.del-modal-desc strong { color: var(--sp-text-primary); }

.pw-field { width: 100%; text-align: left; margin-top: 6px; display: flex; flex-direction: column; gap: 6px; }
.pw-label { font-size: 12.5px; font-weight: 600; color: var(--sp-text-secondary); }
.input-wrap { position: relative; display: flex; align-items: center; }
.input-icon { position: absolute; left: 13px; font-size: 12px; color: var(--sp-text-faint); pointer-events: none; z-index: 1; }
.pw-input {
  width: 100%; height: 42px; padding: 0 40px 0 36px;
  border: 1.5px solid var(--sp-border-strong); border-radius: 10px;
  background: var(--sp-surface-sunken); color: var(--sp-text-primary);
  font-size: 13.5px; font-family: inherit; outline: none;
  transition: border-color .18s, box-shadow .18s, background-color .22s, color .22s;
}
.pw-input:focus { border-color: var(--sp-red); box-shadow: 0 0 0 3px rgba(244,63,94,.12); background: var(--sp-surface); }
.pw-input::placeholder { color: var(--sp-text-faint); }
.pw-toggle { position: absolute; right: 12px; background: none; border: none; cursor: pointer; color: var(--sp-text-faint); font-size: 13px; padding: 4px; transition: color .15s; }
.pw-toggle:hover { color: var(--sp-text-muted); }
.pw-error { display: flex; align-items: center; gap: 6px; font-size: 12px; color: var(--sp-red); margin: 2px 0 0; }

.del-modal-footer { display: flex; gap: 10px; padding: 18px 26px 26px; }
.del-modal-btn {
  flex: 1; height: 42px; display: inline-flex; align-items: center; justify-content: center; gap: 8px;
  font-size: 13.5px; font-weight: 600; font-family: 'Inter', system-ui, sans-serif;
  border-radius: 11px; cursor: pointer; transition: background-color .18s, border-color .18s, opacity .18s, transform .15s;
}
.del-modal-btn:active { transform: scale(.97); }
.del-modal-btn:disabled { opacity: .55; cursor: not-allowed; transform: none; }
.del-modal-btn--cancel { background: var(--sp-surface-raised); border: 1.5px solid var(--sp-border-strong); color: var(--sp-text-secondary); }
.del-modal-btn--cancel:hover:not(:disabled) { background: var(--sp-border); color: var(--sp-text-primary); }
.del-modal-btn--confirm { background: linear-gradient(135deg, #f43f5e, #e11d48); border: none; color: #fff; box-shadow: 0 2px 12px rgba(244,63,94,.35); }
.del-modal-btn--confirm:hover:not(:disabled) { filter: brightness(1.08); box-shadow: 0 4px 20px rgba(244,63,94,.50); transform: translateY(-1px); }

/* ══════════════════════════════════════════════════════════
   RESPONSIVE
   --bleed-x / --bleed-y reclaim the shell's padding at every size,
   --sp-pad-x is the page's own inner side padding. These are the SAME
   values the Add / Edit / Details pages use at every breakpoint.
══════════════════════════════════════════════════════════ */

/* ── Large screens: more breathing room ── */
@media (min-width: 1500px) {
  .sales-page { --sp-gap: 16px; --sp-pad-x: 32px; padding-bottom: 48px; }
}

/* ── Desktop: cards + search + period stay pinned at the very top while the table scrolls.
   The block reaches the page edges on both sides (negative margin + matching padding),
   so no table row can peek out beside it, and a soft shadow shows when it is pinned. ── */
@media (min-width: 901px) {
  .sticky-controls {
    position: sticky; top: var(--sticky-top); z-index: 20;
    background: var(--sp-bg);
    padding: 10px var(--sp-pad-x); margin: -10px calc(-1 * var(--sp-pad-x));
    transition: box-shadow .2s ease;
  }
  .sticky-controls.is-stuck {
    box-shadow: 0 1px 0 var(--sp-border), 0 14px 18px -16px rgba(0, 0, 0, .55);
  }
}

/* ── Tablet landscape ── */
@media (max-width: 1100px) {
  .sales-page { --bleed-x: 22px; --bleed-y: 16px; }
  .kpi-strip { grid-template-columns: repeat(2, minmax(0, 1fr)); }
}

/* ── Tablet / phone, and landscape phones ──
   The sticky block dissolves (display: contents): only the slim search + period
   toolbar is pinned, and the summary cards scroll away with the page. ── */
@media (max-width: 900px), (max-height: 520px) and (orientation: landscape) {
  .sticky-controls { display: contents; }
  .toolbar {
    position: sticky; top: var(--sticky-top); z-index: 30;
    box-shadow: 0 0 0 6px var(--sp-bg), var(--c-shadow-sm);
  }
}

/* ── Back-to-top button (tablet portrait and phones) ── */
@media (max-width: 900px) {
  .back-top {
    position: fixed; z-index: 45;
    --back-top-bottom: 24px;
    right: max(16px, env(safe-area-inset-right));
    bottom: calc(var(--back-top-bottom) + env(safe-area-inset-bottom, 0px));
    width: 42px; height: 42px; border-radius: 50%;
    display: inline-flex; align-items: center; justify-content: center;
    border: 1.5px solid #CBD5E1;
    background: var(--sp-surface);
    color: #475569;
    font-size: 13px; cursor: pointer;
    box-shadow: 0 6px 18px rgba(15, 23, 42, 0.18);
    opacity: 0; transform: translateY(14px) scale(.9); pointer-events: none; visibility: hidden;
    transition: opacity .2s ease, transform .22s var(--sp-ease), visibility 0s linear .22s;
  }
  html[data-theme="dark"] .back-top { border-color: #334155; color: #CBD5E1; }
  .sales-page .back-top:focus,
  .sales-page .back-top:focus-visible,
  .sales-page .back-top:active { outline: none; border-color: #CBD5E1; }
  html[data-theme="dark"] .sales-page .back-top:focus,
  html[data-theme="dark"] .sales-page .back-top:focus-visible,
  html[data-theme="dark"] .sales-page .back-top:active { border-color: #334155; }
  .back-top--on {
    opacity: 1; transform: none; pointer-events: auto; visibility: visible;
    transition: opacity .2s ease, transform .22s var(--sp-ease), visibility 0s;
  }
  .back-top:active { transform: scale(.94); }
  /* sit above the floating selection bar while receipts are selected */
  .sales-page--has-bar .back-top { --back-top-bottom: 84px; }
  /* never sit on top of the date picker's bottom sheet */
  .sales-page--picker .back-top { display: none; }
}

/* ── Tablet portrait ── */
@media (max-width: 900px) {
  .sales-page { --sp-pad-x: 16px; --sp-gap: 12px; padding-bottom: 32px; }
  .sales-page--has-bar { padding-bottom: 110px; }
  .period-group { width: 100%; justify-content: space-between; }
  .period-nav { flex: 1; min-width: 0; justify-content: flex-end; }
  .picker { flex: 0 1 auto; }
}

/* ── Phone ──
   Goals (same as Product List / Reports): edge-to-edge layout that uses the shell's top and side
   padding, a slim pinned toolbar, big touch targets (≥ 40px), receipt cards instead of a table,
   and the date picker as a bottom sheet. */
@media (max-width: 700px) {
  .sales-page {
    --bleed-x: 16px; --bleed-y: 12px; --sp-pad-x: 12px; --sp-gap: 10px;
    padding-bottom: calc(32px + env(safe-area-inset-bottom, 0px));
  }
  .sales-page--has-bar { padding-bottom: calc(110px + env(safe-area-inset-bottom, 0px)); }

  /* Header: title stays on one line, the New Sale / Delete buttons go full width below it */
  .page-eyebrow, .page-title { font-size: 14px; }
  .page-header { flex-direction: column; align-items: stretch; gap: 10px; }
  .header-actions { flex-direction: column; align-items: stretch; gap: 8px; }
  .header-actions .btn { min-height: 44px; }

  /* Summary cards: 2 × 2 grid, icon beside the text (same as the Product List cards) */
  .kpi-strip { gap: 8px; }
  .kpi-card { padding: 10px 11px; gap: 9px; }
  .kpi-icon { width: 32px; height: 32px; font-size: 13px; }
  .kpi-label { font-size: 10px; }
  .kpi-value { font-size: 19px; }
  .kpi-value--text { font-size: 15px; }
  .kpi-hint { font-size: 11px; }

  /* Pinned toolbar: search on top, then Day / Month / Year, then ‹ date › (44px touch targets) */
  .toolbar { flex-direction: column; align-items: stretch; gap: 8px; padding: 8px; }
  .search-field { flex-basis: auto; }
  .search-input { height: 44px; font-size: 16px; }   /* 16px stops iOS zoom */
  .search-kbd { display: none; }
  .period-group { flex-direction: column; align-items: stretch; gap: 8px; }
  .seg { width: 100%; height: 44px; }
  .seg-btn { flex: 1; font-size: 13px; padding: 0 6px; }
  .period-nav { width: 100%; gap: 8px; justify-content: stretch; }
  .icon-btn { width: 44px; height: 44px; border-radius: 11px; font-size: 13px; }
  .picker { flex: 1; min-width: 0; }
  .picker-trigger { width: 100%; min-width: 0; height: 44px; font-size: 14px; }
  .search-note { border-radius: 12px; }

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
  .pk-grab { display: block; width: 36px; height: 4px; margin: 0 auto 8px; border-radius: 4px; background: var(--sp-border-strong); }
  .pk-span { margin-bottom: 8px; }
  .pk-span .seg-btn { padding: 8px 6px; font-size: 13px; }
  .pk-nav { width: 34px; height: 34px; font-size: 11.5px; }
  .pk-title { height: 34px; font-size: 14.5px; }
  .pk-days { gap: 3px; }
  .pk-day { height: 38px; font-size: 13.5px; }
  .pk-cell { height: 44px; font-size: 14px; }
  .pk-link { padding: 8px 10px; font-size: 13px; }
  .pk-range-box strong { font-size: 13px; }

  /* Table card: flat list of receipt cards */
  .table-card { border-radius: 14px; }
  .table-wrap { overflow-x: visible; }

  /* Select all + sort row */
  .mobile-tools {
    display: flex; align-items: center; justify-content: space-between; gap: 10px;
    padding: 10px 14px; border-bottom: 1px solid var(--sp-border);
    background: var(--sp-surface-raised);
  }
  .mobile-selectall { display: inline-flex; align-items: center; gap: 10px; font-size: 13px; font-weight: 600; color: var(--sp-text-secondary); cursor: pointer; min-height: 40px; }
  .mobile-sort { display: inline-flex; align-items: center; gap: 8px; font-size: 12px; font-weight: 600; color: var(--sp-text-faint); min-width: 0; }
  .sort-trigger {
    max-width: 190px; min-width: 0; height: 40px; padding: 0 12px;
    display: inline-flex; align-items: center; justify-content: space-between; gap: 8px;
    border: 1.5px solid var(--sp-border-strong); border-radius: 10px;
    background: var(--sp-surface); color: var(--sp-text-primary);
    font: inherit; font-size: 13px; font-weight: 600; cursor: pointer;
  }
  .sort-trigger i { font-size: 11px; color: var(--sp-text-faint); transition: transform .2s ease; }
  .sort-trigger--open { border-color: var(--sp-accent); box-shadow: 0 0 0 3px var(--sp-ring); }
  .sort-trigger--open i { transform: rotate(180deg); color: var(--sp-accent); }
  .sort-trigger:focus-visible { outline: 2px solid var(--sp-accent); outline-offset: 2px; }
  .sort-trigger-label { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }

  /* Table rows → receipt cards */
  .data-table, .data-table tbody { display: block; width: 100%; }
  .data-table thead { display: none; }

  .data-table tbody tr.row-click {
    display: grid; width: 100%;
    grid-template-columns: auto minmax(0, 1fr) auto;
    grid-template-areas:
      "chk rec  stat"
      "chk cust amt"
      "chk date pay"
      "chk clerk clerk";
    column-gap: 12px; row-gap: 3px;
    padding: 12px 14px;
    border-bottom: 1px solid var(--sp-border);
    align-items: center;
  }
  .data-table tbody tr.row-click:last-of-type { border-bottom: none; }
  .data-table tbody tr.row-click td {
    display: block; min-width: 0; padding: 0; border-bottom: none;
    white-space: normal; overflow-wrap: anywhere;
  }
  .data-table tbody tr.row-click:hover td { background: transparent; }
  .data-table tbody tr.row--selected { background: var(--sp-accent-soft); }
  .data-table tbody tr.row--selected td { background: transparent; }
  .data-table tbody tr.row-highlight { background: var(--sp-accent-soft); }

  .td-chk   { grid-area: chk; width: auto; align-self: center; padding: 6px 2px 6px 0 !important; }
  .td-rec   { grid-area: rec; font-size: 14.5px; }
  .td-stat  { grid-area: stat; justify-self: end; }
  .td-cust  { grid-area: cust; font-size: 13px; font-weight: 600; }
  .td-amt   { grid-area: amt; justify-self: end; text-align: right; font-size: 15px; }
  .td-date  { grid-area: date; font-size: 12px; }
  .td-pay   { grid-area: pay; justify-self: end; font-size: 12px; }
  .td-clerk { grid-area: clerk; font-size: 12px; }
  .td-clerk::before { content: attr(data-label) ' · '; color: var(--sp-text-faint); font-weight: 600; }
  .td-go    { display: none !important; }

  /* Bigger tap target for the checkbox on touch screens (24px, same as Product List) */
  .td-chk .checkbox-wrap { padding: 8px; margin: -8px; }
  .td-chk .checkbox-box, .mobile-selectall .checkbox-box { width: 24px; height: 24px; font-size: 12px; }
  .td-chk .checkbox-wrap input, .mobile-selectall .checkbox-wrap input { width: 24px; height: 24px; }

  /* Empty-state row stays a plain block */
  .data-table tbody tr:not(.row-click) { display: block; }
  .data-table tbody tr:not(.row-click) td { display: block; padding: 40px 16px !important; }

  /* Footer + pager: big Previous / Next, numbers shrink away except the current page */
  .table-footer--pager { flex-direction: column; align-items: stretch; }
  .footer-text { text-align: center; }
  .footer-controls { flex-direction: column; align-items: stretch; gap: 10px; }
  .pager-size { width: 100%; justify-content: center; }
  .pager-size select { height: 40px; padding: 0 12px; }
  .pager { justify-content: center; gap: 6px; flex-wrap: nowrap; }
  .pager-btn { min-width: 40px; height: 40px; }
  .pager-btn--wide { flex: 1; padding: 0 12px; }
  .pager-btn--num:not(.pager-btn--on), .pager-gap { display: none; }

  /* Floating bar: full-width strip at the bottom on phones */
  .float-bar {
    left: 12px; right: 12px; bottom: calc(12px + env(safe-area-inset-bottom, 0px));
    transform: none; justify-content: space-between; gap: 10px; padding: 8px 8px 8px 14px;
  }
  .float-bar-enter-from, .float-bar-leave-to { transform: translateY(22px); }
  .float-btn { height: 42px; padding: 0 14px; }

  /* Modals: a bit more compact so they fit short screens */
  .modal-backdrop { padding: 12px; }
  .del-modal-body, .success-modal-body { padding-left: 20px; padding-right: 20px; }
  .del-modal-footer { padding: 14px 20px 20px; }
  .success-modal-footer { padding: 0 20px 20px; }
  .del-modal-btn { height: 46px; }
  .pw-input { height: 46px; font-size: 16px; } /* 16px stops iOS from zooming in on focus */
}

/* ── Small phone ── */
@media (max-width: 480px) {
  .sort-trigger { max-width: 150px; }
}

/* ── Very narrow phones ── */
@media (max-width: 380px) {
  .sales-page { --sp-pad-x: 10px; }
  .kpi-strip { gap: 6px; }
  .kpi-card { padding: 9px; }
  .data-table tbody tr.row-click { padding: 12px 10px; column-gap: 10px; }
  .mobile-tools { padding: 8px 10px; }
  .seg-btn { font-size: 12.5px; }
  .picker-trigger { font-size: 13px; }
}

/* ── Landscape phones: keep the pinned toolbar short ── */
@media (max-height: 520px) and (orientation: landscape) and (max-width: 1000px) {
  .toolbar { flex-direction: row; align-items: center; padding: 6px 10px; }
  .search-field { flex: 1 1 200px; }
  .search-input, .icon-btn, .picker-trigger { height: 38px; }
  .icon-btn { width: 38px; }
  .seg { height: 38px; width: auto; }
  .period-group { flex-direction: row; align-items: center; width: auto; }
  .period-nav { width: auto; }
  .picker { flex: 0 1 auto; }
  .picker-trigger { width: auto; min-width: 170px; }
  .picker-pop { max-height: 92vh; }
}

@media (prefers-reduced-motion: reduce) {
  .skel-row, .row-highlight td, .success-modal-icon, .kpi-card { animation: none; }
  .sticky-controls { transition: none; }
  .float-bar-enter-active, .float-bar-leave-active { transition: opacity .01s; }
  .back-top { transition: none; }
  .menu-enter-active, .menu-leave-active,
  .menu-enter-active .sort-menu, .menu-leave-active .sort-menu { transition: none; }
  .pop-enter-active, .pop-leave-active { transition: none; }
}
</style>