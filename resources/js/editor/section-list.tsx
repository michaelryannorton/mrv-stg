import { createUsePuck } from '@puckeditor/core';

// The page's top-level blocks by name, with buttons to move, show, hide and open them. Puck's own outline below it
// names a block only by its kind. Buttons rather than dragging, so that order can be changed with a keyboard.

const useEditor = createUsePuck();
const ZONE = 'root:default-zone';

type Item = { type: string; props: { id: string; name?: string; title?: string; hidden?: string } & Record<string, unknown> };

const small = { border: '1px solid #ccc', borderRadius: 4, padding: '0 7px', background: '#fff' } as const;

export default function SectionList() {
    const content = useEditor((s) => s.appState.data.content) as Item[];
    const dispatch = useEditor((s) => s.dispatch);
    const labels = useEditor((s) => s.config.components);

    const name = (item: Item) => item.props.name || item.props.title || labels[item.type]?.label || item.type;

    return (
        <div style={{ padding: '12px 12px 4px', fontSize: 13 }}>
            <p style={{ fontWeight: 600, margin: '0 0 6px' }}>Sections</p>
            <ol style={{ listStyle: 'none', margin: 0, padding: 0, display: 'flex', flexDirection: 'column', gap: 4 }}>
                {content.map((item, index) => {
                    const hidden = item.props.hidden === 'yes';
                    const move = (to: number) => dispatch({ type: 'reorder', sourceIndex: index, destinationIndex: to, destinationZone: ZONE });
                    return (
                        <li key={item.props.id} style={{ display: 'flex', alignItems: 'center', gap: 4 }}>
                            <button
                                type="button"
                                onClick={() => dispatch({ type: 'setUi', ui: { itemSelector: { index, zone: ZONE } } })}
                                style={{ flex: 1, textAlign: 'left', opacity: hidden ? 0.5 : 1, overflow: 'hidden', textOverflow: 'ellipsis' }}
                            >
                                {name(item)}
                                {hidden ? ' (hidden)' : ''}
                            </button>
                            <button
                                type="button"
                                style={small}
                                disabled={index === 0}
                                onClick={() => move(index - 1)}
                                aria-label={`Move ${name(item)} up`}
                            >
                                ↑
                            </button>
                            <button
                                type="button"
                                style={small}
                                disabled={index === content.length - 1}
                                onClick={() => move(index + 1)}
                                aria-label={`Move ${name(item)} down`}
                            >
                                ↓
                            </button>
                            {'hidden' in item.props ? (
                                <button
                                    type="button"
                                    style={small}
                                    aria-label={`${hidden ? 'Show' : 'Hide'} ${name(item)}`}
                                    onClick={() =>
                                        dispatch({
                                            type: 'replace',
                                            destinationIndex: index,
                                            destinationZone: ZONE,
                                            data: { ...item, props: { ...item.props, hidden: hidden ? 'no' : 'yes' } },
                                        })
                                    }
                                >
                                    {hidden ? 'Show' : 'Hide'}
                                </button>
                            ) : null}
                        </li>
                    );
                })}
            </ol>
        </div>
    );
}
