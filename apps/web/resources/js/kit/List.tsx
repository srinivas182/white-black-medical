import type { ReactNode } from 'react';

export interface Column<T> { title: string; cell: (row: T) => ReactNode; right?: boolean }

/** A table where there is room, cards where there is not. It measures its own space, so large text works too. The first column is the name, the last can hold the button. */
export function List<T>({ rows, id, columns, empty, caption }: { rows: T[]; id: (row: T) => string; columns: Column<T>[]; empty: string; caption: string }) {
    if (rows.length === 0) return <p className="rounded-2xl bg-k-tint p-4">{empty}</p>;
    const [head, ...rest] = columns;
    return (
        <div className="@container">
            <table className="hidden w-full @min-[46rem]:table">
                <caption className="sr-only">{caption}</caption>
                <thead>
                    <tr className="border-b-[1.5px] border-line text-left text-mute">
                        {columns.map((c, i) => <th key={c.title || i} scope="col" className={`px-2 pb-2 font-semibold first:pl-0 last:pr-0 ${c.right ? 'text-right' : ''}`}>{c.title || <span className="sr-only">Action</span>}</th>)}
                    </tr>
                </thead>
                <tbody>
                    {rows.map((r) => (
                        <tr key={id(r)} className="border-b border-line last:border-0">
                            {columns.map((c, i) => <td key={c.title || i} className={`whitespace-nowrap px-2 py-3 first:pl-0 last:pr-0 ${c.right ? 'text-right tabular-nums' : ''}`}>{c.cell(r)}</td>)}
                        </tr>
                    ))}
                </tbody>
            </table>
            <ul className="grid gap-2.5 @min-[46rem]:hidden" aria-label={caption}>
                {rows.map((r) => (
                    <li key={id(r)} className="rounded-2xl border-[1.5px] border-line p-3.5">
                        <div className="text-lg">{head?.cell(r)}</div>
                        <div className="mt-2 grid gap-1.5">
                            {rest.map((c, i) => (c.title
                                ? <div key={c.title} className="flex items-center justify-between gap-3"><span className="text-mute">{c.title}</span><span className="text-right">{c.cell(r)}</span></div>
                                : <div key={i} className="mt-1 grid empty:hidden *:w-full">{c.cell(r)}</div>))}
                        </div>
                    </li>
                ))}
            </ul>
        </div>
    );
}
