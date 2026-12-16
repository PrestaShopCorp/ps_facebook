import Vue from 'vue';

export interface ShopCategory { id: number; parent: number; name: string }
export interface ShopProduct {
  id: number; name: string; reference: string; category: number;
}

export interface Exclusions { categories: number[]; products: number[] }

export const ROOT = 2;

export const categories: ShopCategory[] = [
  {id: ROOT, parent: 1, name: 'All categories'},
  {id: 3, parent: 2, name: 'Clothes'},
  {id: 4, parent: 3, name: 'Men'},
  {id: 5, parent: 3, name: 'Women'},
  {id: 6, parent: 2, name: 'Accessories'},
  {id: 7, parent: 6, name: 'Stationery'},
  {id: 8, parent: 6, name: 'Home Accessories'},
  {id: 9, parent: 2, name: 'Art'},
];

export const products: ShopProduct[] = [
  [1, 'Hummingbird printed t-shirt', 'demo_1', 4],
  [2, 'Hummingbird printed sweater', 'demo_3', 5],
  [3, 'The best is yet to come\' Framed poster', 'demo_6', 9],
  [4, 'The adventure begins Framed poster', 'demo_5', 9],
  [5, 'Today is a good day Framed poster', 'demo_7', 9],
  [6, 'Mug The best is yet to come', 'demo_11', 8],
  [7, 'Mug The adventure begins', 'demo_12', 8],
  [20, 'DE Shop Only Mug', 'DE-MUG-1', 8],
  [21, 'DE Shop Only Poster', 'DE-POSTER-1', 9],
].map(([id, name, reference, category]) => ({
  id, name, reference, category,
} as ShopProduct));

export const saved = Vue.observable({
  categories: [] as number[],
  products: [] as number[],
});

export const excludingCategory = (id: number, excluded: number[]): ShopCategory | undefined => {
  let current = categories.find((c) => c.id === id);

  while (current) {
    if (excluded.includes(current.id)) {
      return current;
    }
    const {parent} = current;
    current = categories.find((c) => c.id === parent);
  }
  return undefined;
};

export const countExcluded = (cats: number[], prods: number[]): number => products
  .filter((p) => prods.includes(p.id) || excludingCategory(p.category, cats)).length;

export const isInside = (id: number, parent: number): boolean => !!excludingCategory(id, [parent]);

const split = (state: Exclusions, id: number): Exclusions => ({
  categories: [
    ...state.categories.filter((c) => c !== id),
    ...categories.filter((c) => c.parent === id).map((c) => c.id),
  ],
  products: [
    ...state.products,
    ...products.filter((p) => p.category === id).map((p) => p.id),
  ],
});

export const setCategory = (state: Exclusions, id: number, excluded: boolean): Exclusions => {
  let next = state;
  let owner = excludingCategory(id, next.categories);

  if (excluded && owner) {
    return state;
  }
  while (owner && owner.id !== id) {
    next = split(next, owner.id);
    owner = excludingCategory(id, next.categories);
  }
  const inside = products.filter((p) => isInside(p.category, id)).map((p) => p.id);

  return {
    categories: [
      ...next.categories.filter((c) => !isInside(c, id)),
      ...(excluded ? [id] : []),
    ],
    products: next.products.filter((p) => !inside.includes(p)),
  };
};

export const setProducts = (state: Exclusions, ids: number[], excluded: boolean): Exclusions => {
  let next = state;
  const targets = products.filter((p) => ids.includes(p.id));

  if (excluded) {
    const added = targets
      .filter((p) => !excludingCategory(p.category, next.categories)
        && !next.products.includes(p.id))
      .map((p) => p.id);

    return {...next, products: [...next.products, ...added]};
  }
  targets.forEach((p) => {
    let owner = excludingCategory(p.category, next.categories);

    while (owner) {
      next = split(next, owner.id);
      owner = excludingCategory(p.category, next.categories);
    }
  });
  return {...next, products: next.products.filter((p) => !ids.includes(p))};
};
