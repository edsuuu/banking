import EmbeddedPostgres from 'embedded-postgres';

const postgres = new EmbeddedPostgres({
    databaseDir: process.argv[2],
    port: Number(process.env.DB_PORT),
    user: process.env.DB_USERNAME,
    password: process.env.DB_PASSWORD,
    persistent: true,
    initdbFlags: ['--encoding=UTF8', '--locale=C'],
});

const stop = async () => {
    await postgres.stop();
    process.exit(0);
};

process.on('SIGTERM', stop);
process.on('SIGINT', stop);

await postgres.initialise();
await postgres.start();
await postgres.createDatabase(process.env.DB_DATABASE);
console.log('PRONTO');
