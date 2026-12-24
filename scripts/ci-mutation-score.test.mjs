import { readFileSync } from 'node:fs'
import { describe, expect, it } from 'vitest'
import { parse } from 'yaml'

const workflow = parse(readFileSync(new URL('../.github/workflows/ci.yml', import.meta.url), 'utf8'))

describe('Knowledge Base mutation checks', () => {
    it('requires the shared result for all source files', () => {
        const inputs = workflow.jobs.checks.with
        expect(inputs.mutate).toBe(true)
        expect(inputs['mutate-paths']).toBe('src')
        expect(inputs['mutate-advisory'] ?? false).toBe(false)
        expect(workflow.jobs.ci.needs).toContain('checks')
    })
})
