export default async function* reporter(events) {
  const failures = [];
  let counts;
  for await (const { type, data } of events) {
    if (type === 'test:fail') failures.push({ file: data.file, name: data.name });
    if (type === 'test:summary') counts = data.counts;
  }
  yield JSON.stringify({ counts, failures }) + '\n';
}
