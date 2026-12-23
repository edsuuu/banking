import EmbeddedPostgres from 'embedded-postgres'
const pg = new EmbeddedPostgres({ databaseDir: './pgdata', user: 'banking', password: 'banking', port: 4500, persistent: false, onLog: () => {}, onError: () => {} })
await pg.initialise()
await pg.start()
await pg.createDatabase('banking')
console.log('PRONTO')
const stop = async () => { await pg.stop(); process.exit(0) }
process.on('SIGTERM', stop); process.on('SIGINT', stop)
setInterval(() => {}, 1000)
