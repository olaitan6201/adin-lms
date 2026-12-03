import { useState, type ChangeEvent } from 'react';
import { ManuscriptEditor } from '@/components/learning/ManuscriptEditor';
import type { ContentModule } from '@/types/registry/content';

export function ManuscriptForm({ modules }: { modules: ContentModule[] }) {
    const [selected, setSelected] = useState(modules[0]?.id ?? '');
    const target = modules.find((module) => module.id === selected);

    function choose(event: ChangeEvent<HTMLSelectElement>) {
        setSelected(event.currentTarget.value);
    }

    return (
        <div className="space-y-3">
            <label className="block">
                <span className="label">Module</span>
                <select
                    className="select block w-full"
                    name="lesson"
                    value={selected}
                    onChange={choose}
                    required
                >
                    {modules.map((module) => (
                        <option key={module.id} value={module.id}>
                            Week {module.order} · {module.title}
                        </option>
                    ))}
                </select>
            </label>
            {target === undefined ? (
                <p className="hint">Add a module before authoring its chapter.</p>
            ) : (
                <ManuscriptEditor
                    key={target.id}
                    lesson={{ body: target.objectives, materials: [] }}
                    quizzes={[]}
                />
            )}
        </div>
    );
}
