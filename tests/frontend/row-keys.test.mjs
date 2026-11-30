import assert from 'node:assert/strict';
import { after, before, test } from 'node:test';
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { createElement } from 'react';
import { renderToStaticMarkup } from 'react-dom/server';
import { createServer } from 'vite';

const src = fileURLToPath(new URL('../../resources/js/', import.meta.url));
let server;

before(async () => {
    server = await createServer({
        configFile: false,
        appType: 'custom',
        resolve: { alias: { '@': src } },
        server: { middlewareMode: true, hmr: false, ws: false, watch: null },
    });
});
after(() => server?.close());

async function renderComponent(file, name, props) {
    const components = await server.ssrLoadModule(`/resources/js/${file}.tsx`);

    return renderToStaticMarkup(createElement(components[name], props));
}

function submittedNames(html) {
    return [...html.matchAll(/name="([^"]+)"/g)].map((match) => match[1]);
}

const positionalKey = /key=\{(?:index|i|criterionIndex|levelIndex|`\$\{index[^`]*\}`|`[a-z-]+\$\{index\}`)\}/;
const rowLists = [
    'components/assessments/exams/SetupExam',
    'components/assessments/grading/PolicyBoundaries',
    'components/assessments/questions/RandomTopicSlots',
    'components/assessments/assignments/RubricEditor',
    'components/learning/TeachingProposalForm',
];
const positionalNames = {
    'components/assessments/exams/SetupExam': 'questions[${i}]',
    'components/assessments/grading/PolicyBoundaries': 'boundaries[${index}][minimum]',
    'components/assessments/questions/RandomTopicSlots': 'draws[${i}][bank_id]',
    'components/assessments/assignments/RubricEditor': 'items[${index}][criteria][${criterionIndex}][title]',
    'components/learning/TeachingProposalForm': 'weeks[${i}][title]',
};

test('add/remove row lists key their rows by a stable client identity, not position', () => {
    for (const file of rowLists) {
        const code = readFileSync(`${src}${file}.tsx`, 'utf8');
        assert.doesNotMatch(code, positionalKey, `${file} still keys editable rows by array position`);
        assert.ok(code.includes('clientKey'), `${file} must carry a stable row identifier`);
        assert.ok(code.includes(positionalNames[file]), `${file} must keep its positional server contract`);
    }
});

test('policy rows keep positional input names while identity follows the row', async () => {
    const html = await renderComponent(
        'components/assessments/grading/PolicyBoundaries',
        'PolicyBoundaries',
        {
            boundaries: [
                { clientKey: 'b-second', minimum: '70', grade: 'A' },
                { clientKey: 'b-first', minimum: '0', grade: 'F' },
            ],
            change: () => {},
        },
    );
    assert.deepEqual(submittedNames(html), [
        'boundaries[0][minimum]',
        'boundaries[0][grade]',
        'boundaries[1][minimum]',
        'boundaries[1][grade]',
    ]);
    assert.match(html, /value="70"/);
    assert.match(html, /value="0"/);
    assert.doesNotMatch(html, /clientKey/);
});

test('random draw rows keep positional names and follow their own points value', async () => {
    const html = await renderComponent(
        'components/assessments/questions/RandomTopicSlots',
        'RandomTopicSlots',
        {
            topics: [{ id: 'bank-1', topic: 'Algebra' }],
            draws: [
                { clientKey: 'd-high', points: '4' },
                { clientKey: 'd-low', points: '1' },
            ],
            setDraws: () => {},
        },
    );
    assert.deepEqual(submittedNames(html), [
        'draws[0][bank_id]',
        'draws[0][points]',
        'draws[1][bank_id]',
        'draws[1][points]',
    ]);
    assert.match(html, /value="4"[\s\S]*value="1"/);
    assert.doesNotMatch(html, /clientKey/);
});

test('rubric criteria and levels keep positional names across identities', async () => {
    const html = await renderComponent(
        'components/assessments/assignments/RubricEditor',
        'RubricEditor',
        {
            index: 0,
            maximum: '10',
            criteria: [
                {
                    clientKey: 'c-two',
                    title: 'Clarity',
                    description: '',
                    levels: [
                        { clientKey: 'l-two', label: 'Developing', points: '1', description: '' },
                        { clientKey: 'l-one', label: 'High', points: '2', description: '' },
                    ],
                },
            ],
            onChange: () => {},
        },
    );
    assert.deepEqual(submittedNames(html), [
        'items[0][criteria][0][title]',
        'items[0][criteria][0][description]',
        'items[0][criteria][0][levels][0][label]',
        'items[0][criteria][0][levels][0][points]',
        'items[0][criteria][0][levels][0][description]',
        'items[0][criteria][0][levels][1][label]',
        'items[0][criteria][0][levels][1][points]',
        'items[0][criteria][0][levels][1][description]',
    ]);
    assert.match(html, /value="Developing"/);
    assert.doesNotMatch(html, /clientKey/);
});
