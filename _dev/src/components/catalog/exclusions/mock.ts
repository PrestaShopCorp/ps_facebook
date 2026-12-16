import Vue from 'vue';

export interface ShopCategory { id: number; parent: number; name: string }
export interface ShopProduct {
  id: number; name: string; reference: string; category: number;
}

export const categories: ShopCategory[] = [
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
