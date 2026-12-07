'use strict';

// Offline test of the actual tile script. The DOM and transports are test doubles.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

async function main() {
  const html = fs.readFileSync(path.join(__dirname, '../RoboHubGeraet/module.html'), 'utf8');
  const script = html.match(/<script>\n([\s\S]*?)<\/script>/)[1];
  const app = {};
  const requests = [];
  const element = () => ({classList: {toggle() {}}, style: {removeProperty() {}, setProperty() {}}});
  const kamera = {style: {}};
  const tile = {innerWidth: 1024, innerHeight: 768,
    document: {addEventListener() {}, getElementById: (id) => id === 'kamera' ? kamera : app, querySelector: () => null, documentElement: element(), body: element()},
    addEventListener() {},
    setTimeout() {},
    clearTimeout() {},
    requestAction(...args) { requests.push(args); }
  };
  tile.window = tile;
  vm.createContext(tile);
  vm.runInContext(script, tile, {filename: 'RoboHubGeraet/module.html'});

  const rooms = Array.from({length: 11}, (_, i) => ({id: i + 1, name: i === 0 ? "Enfant's <bureau>" : `Room ${i + 1}`}));
  const eureka = {eureka: true, klasse: 'sauger', raumauswahl: 'fixture-binding', raumLimit: 10, raeumeNeuLaden: true, raeume: rooms};
  tile.handleMessage({...eureka});
  assert.match(app.innerHTML, /Reload rooms/);
  for (const {id} of rooms) { tile.raumWaehlen(id); }
  assert.equal(tile.gewaehlt.length, 10);
  assert.match(app.innerHTML, /disabled onclick="raumWaehlen\(11\)"/);
  tile.raumStarten();
  assert.deepEqual(requests.shift(), ['Raeume', '1,2,3,4,5,6,7,8,9,10@fixture-binding']);
  assert.match(app.innerHTML, /Cleaning Enfant's &lt;bureau&gt;/);

  tile.handleMessage({...eureka, rueck: 'ok'});
  tile.raumWaehlen(3);
  tile.handleMessage({...eureka, raumauswahl: 'fixture-changed'});
  assert.equal(tile.gewaehlt.length, 0);
  tile.raeumeNeuLaden();
  assert.deepEqual(requests.shift(), ['RaeumeLaden', 0]);

  tile.handleMessage({...eureka, raumHinweis: 'Partition token missing', raeume: [], raeumeNeuLaden: false, rueck: 'ok'});
  assert.match(app.innerHTML, /Partition token missing/);
  assert.doesNotMatch(app.innerHTML, /onclick="raeumeNeuLaden/);
  tile.handleMessage({...eureka, zeigen: {raeume: false}});
  assert.doesNotMatch(app.innerHTML, /onclick="(?:raeumeNeuLaden|raumWaehlen)/);
  tile.handleMessage({...eureka, ansicht: 2});
  assert.match(app.innerHTML, /class="kurz"/);
  assert.doesNotMatch(app.innerHTML, /onclick="raeumeNeuLaden/);

  const otherVendor = {klasse: 'sauger', raeume: rooms, raumauswahl: null, zeigen: {raeume: false}};
  tile.handleMessage(otherVendor);
  for (const {id} of rooms) { tile.raumWaehlen(id); }
  assert.equal(tile.gewaehlt.length, 11);
  assert.doesNotMatch(app.innerHTML, /onclick="raumWaehlen/);
  assert.match(app.innerHTML, /onclick="raumStarten/);
  tile.raumStarten();
  assert.deepEqual(requests.shift(), ['Raeume', '1,2,3,4,5,6,7,8,9,10,11|-1|-1|-1']);

  const webTile = {...eureka, eigen: true, bedienung: true, hook: '/fixture', key: 'fixture-key'};
  let requested = false;
  tile.fetch = async (url) => {
    assert.equal(url, '/fixture?cmd=RaeumeLaden&wert=0&key=fixture-key');
    requested = true;
    return {json: async () => ({ok: true, daten: {...webTile, rueck: 'Rooms reloaded', raumauswahl: 'fixture-updated'}})};
  };
  tile.handleMessage({...webTile, rueck: 'ok'});
  tile.raeumeNeuLaden();
  await new Promise(setImmediate);
  assert.equal(requested, true);
  assert.equal(tile.daten.raumauswahl, 'fixture-updated');
  assert.match(app.innerHTML, /Rooms reloaded/);
  console.log('Eureka tile passed: room limit, selection binding, native and WebHook reload, compact view, hidden rooms and shared controls.');
}

main().catch((error) => {
  console.error(error);
  process.exitCode = 1;
});
