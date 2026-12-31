import assert from 'node:assert/strict';
import { resolve } from 'node:path';
import test from 'node:test';
import vue from '@vitejs/plugin-vue';
import { createServer } from 'vite';
import { createSSRApp } from 'vue';
import { renderToString } from 'vue/server-renderer';
import { withRemember } from '../../resources/js/pages/auth/rememberPayload.ts';

test('the Remember me checkbox defaults to checked, can be unchecked, and only submits when checked', async (t) => {
    const vite = await createServer({
        configFile: false,
        envDir: false,
        plugins: [vue()],
        resolve: { alias: { '@': resolve('resources/js') } },
        server: { middlewareMode: true, ws: false, watch: null },
        optimizeDeps: { noDiscovery: true },
    });
    t.after(() => vite.close());

    const { default: RememberMeCheckbox } = await vite.ssrLoadModule(
        '/resources/js/pages/auth/RememberMeCheckbox.vue',
    );

    const checked = await renderToString(
        createSSRApp(RememberMeCheckbox, { label: 'Remember me' }),
    );
    assert.match(checked, /type="checkbox"/);
    assert.match(checked, /\schecked(?:=|\s|>)/);
    assert.match(checked, /Remember me/);

    const unchecked = await renderToString(
        createSSRApp(RememberMeCheckbox, {
            label: 'Remember me',
            modelValue: false,
        }),
    );
    assert.doesNotMatch(unchecked, /\schecked(?:=|\s|>)/);

    assert.deepEqual(withRemember({ email: 'ada@example.com' }, true), {
        email: 'ada@example.com',
        remember: '1',
    });
    assert.deepEqual(withRemember({ email: 'ada@example.com', remember: '1' }, false), {
        email: 'ada@example.com',
    });
});
