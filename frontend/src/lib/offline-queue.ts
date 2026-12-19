"use client";

// Tiny IndexedDB wrapper for the referee's offline queue and last protocol snapshot.

const DB = "liga-referee";
const OPS = "ops";
const SNAPSHOTS = "snapshots";

export type QueuedOp = { key?: number; scope: string; op: Record<string, unknown> };

function open(): Promise<IDBDatabase> {
  return new Promise((resolve, reject) => {
    const req = indexedDB.open(DB, 1);
    req.onupgradeneeded = () => {
      const db = req.result;
      db.createObjectStore(OPS, { keyPath: "key", autoIncrement: true }).createIndex("scope", "scope");
      db.createObjectStore(SNAPSHOTS);
    };
    req.onsuccess = () => resolve(req.result);
    req.onerror = () => reject(req.error);
  });
}

function tx<T>(store: string, mode: IDBTransactionMode, fn: (s: IDBObjectStore) => IDBRequest<T>): Promise<T> {
  return open().then(
    (db) =>
      new Promise<T>((resolve, reject) => {
        const t = db.transaction(store, mode);
        const req = fn(t.objectStore(store));
        t.oncomplete = () => resolve(req.result);
        t.onerror = () => reject(t.error);
      }),
  );
}

export const offlineQueue = {
  add: (scope: string, op: Record<string, unknown>) => tx(OPS, "readwrite", (s) => s.add({ scope, op })),
  all: (scope: string) => tx<QueuedOp[]>(OPS, "readonly", (s) => s.index("scope").getAll(scope) as IDBRequest<QueuedOp[]>),
  remove: (keys: number[]) =>
    open().then(
      (db) =>
        new Promise<void>((resolve, reject) => {
          const t = db.transaction(OPS, "readwrite");
          keys.forEach((k) => t.objectStore(OPS).delete(k));
          t.oncomplete = () => resolve();
          t.onerror = () => reject(t.error);
        }),
    ),
  saveSnapshot: (scope: string, data: unknown) => tx(SNAPSHOTS, "readwrite", (s) => s.put(data, scope)),
  loadSnapshot: <T>(scope: string) => tx<T | undefined>(SNAPSHOTS, "readonly", (s) => s.get(scope) as IDBRequest<T | undefined>),
};
