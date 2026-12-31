const fs = require('fs')
const path = require('path')
const { execFileSync } = require('child_process')
const { E2E, ROOT, SERVER_ENV } = require('./env')

const DATA = path.join(E2E, '.tmp/data.json')

/** Runs support/fixtures.php and returns its JSON answer. */
function fixtures(...args) {
    const out = execFileSync('php', [path.join(__dirname, 'fixtures.php'), ...args.map(String)], { cwd: ROOT, env: SERVER_ENV, encoding: 'utf8' })
    return JSON.parse(out.trim().split('\n').pop())
}

const save_data = data => fs.writeFileSync(DATA, JSON.stringify(data, null, 2))
const load_data = () => JSON.parse(fs.readFileSync(DATA, 'utf8'))

module.exports = { fixtures, save_data, load_data }
