const fs = require('fs')
const path = require('path')
const { E2E } = require('./env')
const { fixtures, save_data } = require('./fixtures')

const LOCK = path.join(E2E, '.tmp/run.lock')

// Two runs share the test rows and would delete each other's data, also on different ports.
function lock() {
    try {
        fs.writeFileSync(LOCK, String(process.pid), { flag: 'wx' })
    } catch (e) {
        if (e.code !== 'EEXIST') throw e
        const pid = Number(fs.readFileSync(LOCK, 'utf8'))
        let running = false
        try { running = pid > 0 && process.kill(pid, 0) } catch (err) { running = err.code === 'EPERM' }
        if (running) throw new Error(`Another E2E run is active (process ${pid}). Wait until it ends.`)
        fs.writeFileSync(LOCK, String(process.pid))   // left by an interrupted run
    }
}

// Runs before the tests; the returned function runs after them, passed or failed.
module.exports = async () => {
    lock()
    try {
        save_data(fixtures('seed'))
    } catch (e) {
        fs.rmSync(LOCK, { force: true })
        throw e
    }
    return async () => {
        try {
            console.log('E2E cleanup:', JSON.stringify(fixtures('cleanup')))
        } finally {
            fs.rmSync(LOCK, { force: true })
        }
    }
}
