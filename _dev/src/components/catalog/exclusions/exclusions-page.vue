<template>
  <b-card
    id="catalogExclusions"
    no-body
    class="exclusions m-3"
  >
    <b-card-body>
      <div class="d-flex align-items-center">
        <b-button
          class="mr-3"
          variant="outline-secondary"
          @click="$router.push({name: 'Catalog'})"
        >
          <i class="material-icons material-icons-round">keyboard_backspace</i>
          {{ $t('catalogSummary.backButton') }}
        </b-button>
        <h1 class="mb-0">
          {{ $t('catalogExclusions.title') }}
        </h1>
      </div>
      <p class="exclusions__block">
        {{ $t('catalogExclusions.intro') }}
      </p>

      <div
        v-if="loading"
        class="exclusions__block text-center"
      >
        <div class="spinner" />
      </div>

      <b-alert
        v-else-if="loadError"
        show
        variant="danger"
        class="exclusions__block d-flex align-items-center justify-content-between"
      >
        {{ $t('catalogExclusions.loadError') }}
        <b-button
          variant="outline-secondary"
          class="ml-3"
          @click="load"
        >
          {{ $t('catalogExclusions.retry') }}
        </b-button>
      </b-alert>

      <section
        v-if="ready"
        class="exclusions__block"
      >
        <h3>{{ $t('catalogExclusions.categoriesTitle') }}</h3>
        <div class="exclusions-tree">
          <div class="exclusions-tree__actions">
            <b-button
              variant="link"
              class="p-0 text-body font-weight-normal"
              @click="toggleAll"
            >
              <i class="material-icons">{{ closed.length ? 'expand_more' : 'expand_less' }}</i>
              {{ $t(closed.length ? 'catalogExclusions.expand' : 'catalogExclusions.collapse') }}
            </b-button>
          </div>
          <div
            v-for="category in visibleTree"
            :key="category.id"
            class="exclusions-tree__item"
            :style="{paddingLeft: `${category.depth * 1.5}rem`}"
          >
            <button
              v-if="category.hasChildren && category.depth"
              type="button"
              class="exclusions-tree__toggle"
              :aria-expanded="`${!closed.includes(category.id)}`"
              :aria-label="$t(closed.includes(category.id)
                ? 'catalogExclusions.expandCategory'
                : 'catalogExclusions.collapseCategory', {name: category.name})"
              @click="toggleBranch(category.id)"
            >
              <i class="material-icons">
                {{ closed.includes(category.id) ? 'chevron_right' : 'expand_more' }}
              </i>
            </button>
            <span
              v-else
              class="exclusions-tree__toggle"
            />
            <b-form-checkbox
              :key="`category-${category.id}-${controlsKey}`"
              :checked="covered.has(category.id)"
              :disabled="saving"
              :indeterminate="isPartial(category.id)"
              @change="toggleCategory(category.id, $event)"
            >
              {{ category.name }} ({{ category.count }})
            </b-form-checkbox>
          </div>
        </div>
        <small class="exclusions__help d-block text-muted">
          {{ $t('catalogExclusions.categoryHelp') }}
        </small>
      </section>

      <section
        v-if="ready"
        class="exclusions__block"
      >
        <h3>{{ $t('catalogExclusions.productsTitle', {count: total}) }}</h3>
        <b-alert
          :show="!!actionError"
          variant="danger"
          dismissible
          @dismissed="actionError = false"
        >
          {{ $t('catalogExclusions.actionError') }}
        </b-alert>
        <b-table-simple responsive>
          <b-thead>
            <b-tr>
              <b-th class="exclusions__check-column">
                <b-form-checkbox
                  :key="`all-${controlsKey}`"
                  :checked="allShown"
                  :indeterminate="!allShown && shown.some(isExcluded)"
                  :disabled="!shown.length || saving"
                  @change="toggleShown"
                >
                  {{ $t('catalogExclusions.excludeAll') }}
                </b-form-checkbox>
              </b-th>
              <b-th>{{ $t('catalogExclusions.id') }}</b-th>
              <b-th>{{ $t('catalogExclusions.name') }}</b-th>
              <b-th>{{ $t('catalogExclusions.reference') }}</b-th>
              <b-th>{{ $t('catalogExclusions.category') }}</b-th>
            </b-tr>
            <b-tr class="column-filters">
              <b-td />
              <b-td class="exclusions__id-column">
                <b-form-input
                  v-model="filters.id"
                  :placeholder="$t('catalogExclusions.id')"
                  :aria-label="$t('catalogExclusions.searchId')"
                />
              </b-td>
              <b-td>
                <b-form-input
                  v-model="filters.name"
                  :placeholder="$t('catalogExclusions.searchName')"
                  :aria-label="$t('catalogExclusions.searchName')"
                />
              </b-td>
              <b-td>
                <b-form-input
                  v-model="filters.reference"
                  :placeholder="$t('catalogExclusions.searchReference')"
                  :aria-label="$t('catalogExclusions.searchReference')"
                />
              </b-td>
              <b-td>
                <b-form-input
                  v-model="filters.category"
                  :placeholder="$t('catalogExclusions.searchCategory')"
                  :aria-label="$t('catalogExclusions.searchCategory')"
                />
              </b-td>
            </b-tr>
          </b-thead>
          <b-tbody :class="{'exclusions__rows--loading': productsLoading}">
            <b-tr v-if="productsError">
              <b-td
                colspan="5"
                class="text-center"
              >
                {{ $t('catalogExclusions.productsError') }}
                <b-button
                  variant="link"
                  class="p-0 ml-2"
                  @click="loadProducts"
                >
                  {{ $t('catalogExclusions.retry') }}
                </b-button>
              </b-td>
            </b-tr>
            <b-tr v-else-if="productsLoading && !shown.length">
              <b-td
                colspan="5"
                class="text-center"
              >
                <div class="spinner" />
              </b-td>
            </b-tr>
            <b-tr v-else-if="!shown.length">
              <b-td
                colspan="5"
                class="text-center text-muted"
              >
                {{ $t('catalogExclusions.noProducts') }}
              </b-td>
            </b-tr>
            <b-tr
              v-for="product in shown"
              v-else
              :key="product.id"
            >
              <b-td class="align-middle">
                <b-form-checkbox
                  :key="`product-${product.id}-${controlsKey}`"
                  :checked="isExcluded(product)"
                  :disabled="saving"
                  :aria-label="$t('catalogExclusions.excludeProduct', {name: product.name})"
                  @change="toggleProducts([product.id], $event)"
                />
              </b-td>
              <b-td class="align-middle">
                {{ product.id }}
              </b-td>
              <b-td class="align-middle">
                {{ product.name }}
              </b-td>
              <b-td class="align-middle">
                {{ product.reference }}
              </b-td>
              <b-td class="align-middle">
                {{ product.category }}
              </b-td>
            </b-tr>
          </b-tbody>
        </b-table-simple>
        <b-pagination
          v-if="productsTotal > perPage"
          v-model="page"
          :total-rows="productsTotal"
          :per-page="perPage"
          align="center"
          class="mt-3 mb-0"
        />
      </section>
    </b-card-body>

    <b-card-footer
      v-if="ready"
      class="exclusions__footer"
    >
      <b-alert
        ref="saveErrorBar"
        :show="!!saveError"
        variant="danger"
        dismissible
        tabindex="-1"
        class="mb-3"
        @dismissed="saveError = ''"
      >
        {{ saveError && $t(saveError) }}
      </b-alert>
      <div class="d-flex align-items-center justify-content-between">
        <b-button
          variant="outline-secondary"
          :disabled="!changed || busy"
          @click="reset"
        >
          {{ $t('catalogExclusions.cancel') }}
        </b-button>
        <span
          role="status"
          class="exclusions__status"
        >
          <span
            v-if="justSaved"
            class="exclusions__saved text-success"
          >{{ $t('catalogExclusions.saved') }}</span>
          {{ $t('catalogExclusions.excludedCount', {count: total, all}) }}
          <b-button
            v-if="draft.categoryIds.length || draft.productIds.length"
            variant="link"
            class="p-0 ml-2"
            :disabled="busy"
            @click="clearAll"
          >
            {{ $t('catalogExclusions.clearAll') }}
          </b-button>
        </span>
        <b-button
          ref="saveButton"
          variant="primary"
          class="exclusions__save"
          :class="{disabled: !canSave}"
          :aria-disabled="`${!canSave}`"
          :aria-busy="`${saving}`"
          @click="save"
        >
          <span :class="{invisible: saving}">{{ $t('catalogExclusions.save') }}</span>
          <span
            v-if="saving"
            class="spinner"
          />
        </b-button>
      </div>
    </b-card-footer>
  </b-card>
</template>

<script lang="ts">
import Vue, {defineComponent, markRaw} from 'vue';
import {debounce} from 'debounce';
import {fetchShop} from '@/lib/api/shopClient';
import {
  CategoryIndex, countExcluded, coveredCategories, ExclusionProduct, Exclusions, indexCategories,
  partialCategories, productCount, setCategory, setProducts, ShopCategory,
} from './selection';

const maxExclusions = 20000;

type TreeLine = ShopCategory & {depth: number; count: number; hasChildren: boolean};

type Filters = {id: string; name: string; reference: string; category: string};

const emptyFilters = (): Filters => ({
  id: '', name: '', reference: '', category: '',
});

const copy = (state: Exclusions): Exclusions => ({
  categoryIds: [...state.categoryIds],
  productIds: [...state.productIds],
});

const buildTree = (index: CategoryIndex, id: number, depth = 0): TreeLine[] => {
  const category = index.byId.get(id);

  if (!category) {
    return [];
  }
  const children = index.children.get(id) ?? [];

  return [
    {
      ...category,
      depth,
      count: productCount(index, id),
      hasChildren: !!children.length,
    },
    ...children.flatMap((child) => buildTree(index, child, depth + 1)),
  ];
};

export default defineComponent({
  name: 'ExclusionsPage',
  data() {
    return {
      loading: true,
      loadError: false,
      ready: false,
      index: markRaw(indexCategories([])) as CategoryIndex,
      tree: [] as TreeLine[],
      closed: [] as number[],
      filters: emptyFilters(),
      appliedFilters: emptyFilters(),
      shown: [] as ExclusionProduct[],
      page: 1,
      perPage: 50,
      productsTotal: 0,
      productsLoading: false,
      productsError: false,
      productsRequest: 0,
      productCategories: markRaw(new Map<number, number>()),
      categoryProducts: markRaw(new Map<number, number[]>()),
      knownProducts: 0,
      pending: 0,
      queue: Promise.resolve() as Promise<void>,
      actionError: false,
      saving: false,
      saveError: '',
      controlsKey: 0,
      justSaved: false,
      saved: {categoryIds: [], productIds: []} as Exclusions,
      draft: {categoryIds: [], productIds: []} as Exclusions,
      debouncedApplyFilters: undefined as undefined | ReturnType<typeof debounce>,
    };
  },
  computed: {
    all(): number {
      return this.ready ? productCount(this.index, this.index.root) : 0;
    },
    total(): number {
      return countExcluded(this.index, this.draft);
    },
    covered(): Set<number> {
      return coveredCategories(this.index, this.draft.categoryIds);
    },
    excludedProducts(): Set<number> {
      return new Set(this.draft.productIds);
    },
    partial(): Set<number> {
      const {knownProducts, productCategories} = this;

      return partialCategories(
        this.index,
        this.draft,
        (id) => (knownProducts ? productCategories.get(id) : undefined),
      );
    },
    canSave(): boolean {
      return this.changed && !this.busy;
    },
    busy(): boolean {
      return this.saving || this.pending > 0;
    },
    changed(): boolean {
      const key = (v: Exclusions) => JSON.stringify([
        [...v.categoryIds].sort(), [...v.productIds].sort(),
      ]);

      return key(this.draft) !== key(this.saved);
    },
    filtered(): boolean {
      return Object.values(this.appliedFilters).some((term) => !!term.trim());
    },
    allShown(): boolean {
      return !!this.shown.length && this.shown.every(this.isExcluded);
    },
    visibleTree(): TreeLine[] {
      const hidden = new Set<number>();

      this.closed.forEach((id) => coveredCategories(this.index, [id])
        .forEach((c) => c !== id && hidden.add(c)));
      return this.tree.filter((c) => !hidden.has(c.id));
    },
  },
  watch: {
    filters: {
      deep: true,
      handler() {
        this.debouncedApplyFilters?.();
      },
    },
    page() {
      this.loadProducts();
    },
  },
  created() {
    this.debouncedApplyFilters = debounce(this.applyFilters, 300);
  },
  mounted() {
    this.load();
  },
  beforeDestroy() {
    this.debouncedApplyFilters?.clear();
  },
  methods: {
    categoryOf(productId: number): number | undefined {
      return this.productCategories.get(productId);
    },
    remember(products: ExclusionProduct[]): void {
      products.forEach((p) => this.productCategories.set(p.id, p.categoryId));
      this.knownProducts = this.productCategories.size;
    },
    async load(): Promise<void> {
      this.loading = true;
      this.loadError = false;
      try {
        const [categories, saved] = await Promise.all([
          fetchShop('GetExclusionCategories'),
          fetchShop('GetProductExclusions'),
        ]);
        const index = indexCategories(categories as ShopCategory[]);

        this.index = markRaw(index);
        this.tree = buildTree(index, index.root).map((line) => (line.id === index.root
          ? {...line, name: this.$t('catalogExclusions.allCategories') as string}
          : line));
        this.saved = await this.withKnownProducts(saved as Exclusions);
        this.draft = copy(this.saved);
        this.ready = true;
        this.page = 1;
        this.loadProducts();
      } catch (error) {
        console.error(error);
        this.loadError = true;
      } finally {
        this.loading = false;
      }
    },
    async loadProducts(): Promise<void> {
      this.productsRequest += 1;
      const request = this.productsRequest;

      this.productsLoading = true;
      this.productsError = false;
      try {
        const {total, products} = await fetchShop('GetExclusionProducts', {
          page: this.page,
          filters: this.appliedFilters,
          excluded: this.saved,
        });

        if (request !== this.productsRequest) {
          return;
        }
        this.remember(products);
        this.shown = products;
        this.productsTotal = total;
      } catch (error) {
        if (request !== this.productsRequest) {
          return;
        }
        console.error(error);
        this.shown = [];
        this.productsError = true;
      } finally {
        if (request === this.productsRequest) {
          this.productsLoading = false;
        }
      }
    },
    applyFilters(): void {
      this.appliedFilters = {...this.filters};
      if (this.page === 1) {
        this.loadProducts();
      } else {
        this.page = 1;
      }
    },
    rememberCategories(categories: {[productId: string]: number}): void {
      Object.entries(categories).forEach(([id, category]) => {
        this.productCategories.set(Number(id), category);
      });
      this.knownProducts = this.productCategories.size;
    },
    async withKnownProducts(state: Exclusions): Promise<Exclusions> {
      const missing = state.productIds.filter((id) => !this.productCategories.has(id));

      if (missing.length) {
        const {categories} = await fetchShop('GetExclusionProductIds', {productIds: missing});

        this.rememberCategories(categories);
      }
      return {
        categoryIds: [...state.categoryIds],
        productIds: state.productIds.filter((id) => this.productCategories.has(id)),
      };
    },
    async loadCategoryProductIds(categoryId: number): Promise<number[]> {
      const known = this.categoryProducts.get(categoryId);

      if (known) {
        return known;
      }
      const {ids, categories} = await fetchShop('GetExclusionProductIds', {categoryId});

      this.categoryProducts.set(categoryId, ids);
      this.rememberCategories(categories);
      return ids;
    },
    change(update: (state: Exclusions) => Promise<Exclusions>): Promise<void> {
      if (this.saving) {
        this.controlsKey += 1;
        return this.queue;
      }
      this.justSaved = false;
      this.pending += 1;
      this.queue = this.queue.then(async () => {
        const before = this.draft;

        try {
          this.draft = await update(before);
          this.actionError = false;
        } catch (error) {
          console.error(error);
          this.actionError = true;
        } finally {
          if (this.draft === before) {
            this.controlsKey += 1;
          }
          this.pending -= 1;
        }
      });
      return this.queue;
    },
    isPartial(id: number): boolean {
      return !this.covered.has(id) && this.partial.has(id);
    },
    toggleCategory(id: number, excluded: boolean): Promise<void> {
      return this.change((state) => setCategory(
        this.index, state, id, excluded, this.categoryOf, this.loadCategoryProductIds,
      ));
    },
    toggleProducts(ids: number[], excluded: boolean): Promise<void> {
      return this.change((state) => setProducts(
        this.index, state, ids, excluded, this.categoryOf, this.loadCategoryProductIds,
      ));
    },
    toggleShown(excluded: boolean): Promise<void> {
      if (!this.filtered) {
        return this.toggleCategory(this.index.root, excluded);
      }
      const filters = {...this.appliedFilters};

      return this.change(async (state) => {
        const {ids, categories} = await fetchShop('GetExclusionProductIds', {filters});

        this.rememberCategories(categories);
        return setProducts(
          this.index, state, ids, excluded, this.categoryOf, this.loadCategoryProductIds,
        );
      });
    },
    async clearAll(): Promise<void> {
      this.focusSave();
      await this.change(async () => ({categoryIds: [], productIds: []}));
      this.focusSave();
    },
    focusRef(name: string): void {
      this.$nextTick(() => {
        const target = this.$refs[name] as Vue | HTMLElement | undefined;
        const element = target instanceof HTMLElement ? target : target?.$el;

        (element as HTMLElement | undefined)?.focus();
      });
    },
    focusSaveError(): void {
      this.focusRef('saveErrorBar');
    },
    focusSave(): void {
      this.focusRef('saveButton');
    },
    isExcluded(product: ExclusionProduct): boolean {
      return this.covered.has(product.categoryId) || this.excludedProducts.has(product.id);
    },
    toggleBranch(id: number): void {
      this.closed = this.closed.includes(id)
        ? this.closed.filter((i) => i !== id)
        : [...this.closed, id];
    },
    toggleAll(): void {
      this.closed = this.closed.length
        ? []
        : this.tree.filter((c) => c.hasChildren && c.depth).map((c) => c.id);
    },
    reset(): void {
      this.draft = copy(this.saved);
    },
    async save(): Promise<void> {
      if (!this.canSave) {
        return;
      }
      this.justSaved = false;
      if (Math.max(this.draft.categoryIds.length, this.draft.productIds.length) > maxExclusions) {
        this.saveError = 'catalogExclusions.tooManyError';
        this.focusSaveError();
        return;
      }
      this.saving = true;
      this.saveError = '';
      try {
        await this.queue;
        const response = await fetchShop('SaveProductExclusions', copy(this.draft));

        if (!response.success) {
          throw new Error(response.message);
        }
        this.saved = await this.withKnownProducts({
          categoryIds: response.categoryIds,
          productIds: response.productIds,
        });
        this.reset();
        this.justSaved = true;
        this.loadProducts();
        this.focusSave();
      } catch (error) {
        console.error(error);
        this.saveError = 'catalogExclusions.saveError';
        this.focusSaveError();
      } finally {
        this.saving = false;
      }
    },
  },
});
</script>
