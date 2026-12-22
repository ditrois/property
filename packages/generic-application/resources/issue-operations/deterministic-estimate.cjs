'use strict';
const __runtimeData = require("../runtime-data.cjs");

const { policyRepository } = require('./repository-identity.cjs');

function issueLabelNames(issue) {
  return (issue.labels ?? [])
    .map((label) => (typeof label === 'string' ? label : label?.name))
    .filter(Boolean);
}

function findDeterministicEstimateRule(rules, repository, issue) {
  const labels = issueLabelNames(issue);

  return rules.find((rule) => {
    const titlePattern = rule.title_pattern;
    const labelPattern = rule.label_pattern;
    const repositoryMatches =
      policyRepository(rule.repository) === policyRepository(repository);
    const titleMatches = !titlePattern || new RegExp(titlePattern, 'i').test(issue.title ?? '');
    const labelMatches = !labelPattern
      || labels.some((label) => new RegExp(labelPattern, 'i').test(label));

    return repositoryMatches
      && Boolean(titlePattern || labelPattern)
      && titleMatches
      && labelMatches;
  });
}

async function loadDeterministicEstimateRules(github) {
  const response = await github.rest.repos.getContent({
    owner: __runtimeData.text("extension.javascript.JS_0fdc43ecbc95c8130d676d77"),
    repo: '.github',
    path: '.github/project-estimate-rules.json',
    ref: 'main',
  });

  if (Array.isArray(response.data) || !response.data.content) {
    throw new Error('Could not load the organization estimate rules.');
  }

  const rules = JSON.parse(
    Buffer.from(response.data.content, 'base64').toString('utf8'),
  );

  if (!Array.isArray(rules)) {
    throw new Error('Organization estimate rules must be a JSON array.');
  }

  return rules;
}

async function setProjectEstimate(github, { projectId, itemId, fieldId, estimate }) {
  await github.graphql(
    `mutation($projectId:ID!,$itemId:ID!,$fieldId:ID!,$estimate:Float!){
      updateProjectV2ItemFieldValue(input:{
        projectId:$projectId,
        itemId:$itemId,
        fieldId:$fieldId,
        value:{number:$estimate}
      }){
        projectV2Item{id}
      }
    }`,
    {
      projectId,
      itemId,
      fieldId,
      estimate: Number(estimate),
    },
  );
}

module.exports = {
  findDeterministicEstimateRule,
  issueLabelNames,
  loadDeterministicEstimateRules,
  setProjectEstimate,
};
